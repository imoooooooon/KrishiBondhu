<?php

namespace App\Services;

use App\Exceptions\NegotiationConflictException;
use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\PriceOffer;
use App\Models\PriceOfferEvent;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Every write in a bulk price negotiation (F3 spec §7, §9, §13). Controllers call this after the policy and the
 * Form Request have checked who is asking and the number formats. The same rules serve crop listings (F1) and
 * farm-supply products (F25): the item models answer the few catalog questions (HasBulkOfferTerms + offer*()).
 *
 * The pattern used in every write:
 *  1. Start a transaction and lock the ITEM row first (SELECT ... FOR UPDATE), then the thread. Always this order,
 *     so two transactions never wait for each other forever. An owner's price edit also locks the item row, so an
 *     edit and an acceptance take turns: an old price can never be accepted after the owner changed the terms.
 *  2. Re-read everything on the locked rows: who may act, the expected version, whose turn it is, the item's terms.
 *  3. Append ONE timeline event and update the thread (version + 1) in the same transaction, or nothing at all.
 *
 * The seller's private lowest price (bulk_min_unit_price) is only ever compared here, on the server. A buyer whose
 * price is below it gets one fixed message that never contains the amount or how far away they were.
 * Stock is never changed here: an agreement fixes a price; F5 (orders) checks and takes stock later.
 */
class NegotiationService
{
    /** Opening results for the controller's message. */
    public const OPENED = 'opened';

    public const REPLAYED = 'replayed';     // the same form arrived again (double tap, retry): nothing new

    public const ALREADY_OPEN = 'already_open'; // this buyer already negotiates on this item: the new price was not sent

    /** The four replies a participant can send, and the timeline event each one writes. */
    public const ACTIONS = [
        'counter' => PriceOfferEvent::KIND_COUNTER,
        'accept' => PriceOfferEvent::KIND_ACCEPT,
        'decline' => PriceOfferEvent::KIND_DECLINE,
        'withdraw' => PriceOfferEvent::KIND_WITHDRAW,
    ];

    /**
     * A buyer offers a price per unit for a quantity of an item. Returns the thread and what happened
     * (OPENED, REPLAYED or ALREADY_OPEN).
     *
     * @return array{0: PriceOffer, 1: string}
     */
    public function open(User $buyer, CropListing|AgriculturalProduct $item, string $quantity, string $unitPrice, string $submissionToken): array
    {
        if ($buyer->id === $item->offerOwnerId()) {
            throw new AuthorizationException(__('You cannot make an offer on your own item.'));
        }

        try {
            return DB::transaction(function () use ($buyer, $item, $quantity, $unitPrice, $submissionToken) {
                $locked = $this->lockItemRow($item::class, $item->getKey());

                // A retry of a form that was already saved gets its original thread, even if things moved on since.
                $replay = PriceOffer::query()->where('buyer_id', $buyer->id)->where('submission_token', $submissionToken)->first();
                if ($replay) {
                    return [$this->sameOpeningOrFail($replay, $locked, $quantity, $unitPrice), self::REPLAYED];
                }

                if ($locked === null || ! $locked->isOpenForOffers()) {
                    throw ValidationException::withMessages(['offer' => __('This item is no longer available.')]);
                }
                if (! $locked->acceptsBulkOffers()) {
                    throw ValidationException::withMessages(['offer' => __('This item is sold at the fixed price only. It does not take bulk offers.')]);
                }

                // One open negotiation per buyer and item. Still valid: send the buyer there, the new price is NOT sent.
                $existing = PriceOffer::openFor($buyer, $locked);
                if ($existing) {
                    $existing->setRelation($this->itemRelation($locked), $locked);
                    if ($existing->termsStillValid()) {
                        return [$existing, self::ALREADY_OPEN];
                    }
                }

                $this->assertValidOpening($locked, $quantity, $unitPrice);

                // The old thread's terms changed: close it (history kept) before the fresh, valid offer replaces it.
                if ($existing) {
                    $this->markUnavailable($existing);
                }

                $offer = new PriceOffer;
                $offer->forceFill([
                    'buyer_id' => $buyer->id,
                    'seller_id' => $locked->offerOwnerId(),
                    'crop_listing_id' => $locked instanceof CropListing ? $locked->id : null,
                    'agricultural_product_id' => $locked instanceof AgriculturalProduct ? $locked->id : null,
                    'item_name' => $locked->offerTitle(),
                    'unit_code' => $locked->unit_code,
                    'currency' => 'BDT',
                    'quantity' => $quantity,
                    'listed_unit_price' => $locked->offerListedPrice(),
                    'terms_revision' => $locked->terms_revision,
                    'status' => PriceOffer::STATUS_WAITING_SELLER,
                    'open_slot' => 1,
                    'current_unit_price' => $unitPrice,
                    'version' => 1,
                    'submission_token' => $submissionToken,
                ])->save();

                $this->appendEvent($offer, 1, PriceOfferEvent::KIND_OFFER, $buyer, $unitPrice, null);

                return [$offer, self::OPENED];
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two copies of the same form, or two first offers by this buyer, raced past the checks above.
            // The unique keys let exactly one in: return that winner, never a second thread or event.
            $winner = PriceOffer::query()->where('buyer_id', $buyer->id)->where('submission_token', $submissionToken)->first();
            if ($winner) {
                return [$winner, self::REPLAYED];
            }
            $open = PriceOffer::openFor($buyer, $item);
            if ($open) {
                return [$open, self::ALREADY_OPEN];
            }

            throw $e;
        }
    }

    /**
     * A participant replies: counter (new price), accept, decline or withdraw. $expectedVersion is the version the
     * page was opened with; $responseToken is the reply form's own token, so a retry is recognised.
     */
    public function respond(User $actor, PriceOffer $offer, string $action, int $expectedVersion, string $responseToken, ?string $unitPrice = null): PriceOffer
    {
        $kind = self::ACTIONS[$action] ?? throw new InvalidArgumentException("Unknown negotiation action [$action].");

        // Done in a transaction that RETURNS whether the terms were still valid, instead of throwing inside it:
        // closing an outdated thread must be committed before the person sees the conflict page.
        [$locked, $termsValid] = DB::transaction(function () use ($actor, $offer, $action, $kind, $expectedVersion, $responseToken, $unitPrice) {
            $item = $this->lockItemRow($offer->crop_listing_id !== null ? CropListing::class : AgriculturalProduct::class,
                $offer->crop_listing_id ?? $offer->agricultural_product_id);
            $locked = PriceOffer::query()->whereKey($offer->getKey())->lockForUpdate()->firstOrFail();
            if ($item !== null) {
                $locked->setRelation($this->itemRelation($item), $item);
            }

            // A stranger learns nothing, not even whether the thread exists.
            if (! $locked->isParticipant($actor)) {
                throw (new ModelNotFoundException)->setModel(PriceOffer::class, [$offer->id]);
            }

            // The same reply sent twice (double tap, lost connection): the first one already counted.
            $replay = PriceOfferEvent::query()->where('price_offer_id', $locked->id)->where('response_token', $responseToken)->first();
            if ($replay) {
                $samePrice = $kind !== PriceOfferEvent::KIND_COUNTER
                    || ($unitPrice !== null && BigDecimal::of((string) $replay->unit_price)->isEqualTo($unitPrice));
                if ($replay->actor_id === $actor->id && $replay->kind === $kind && $samePrice) {
                    return [$locked, true];
                }

                throw new NegotiationConflictException($locked, __('This form was already used for a different reply. Review the latest proposal and answer again.'));
            }

            if ($locked->version !== $expectedVersion) {
                throw new NegotiationConflictException($locked, __('This offer has changed. Review the latest proposal.'));
            }
            if (! $locked->isOpen()) {
                throw new NegotiationConflictException($locked, __('This negotiation has already finished.'));
            }

            // Whose move is it? The recipient of the latest proposal answers it; its author may only withdraw it.
            $allowed = $action === 'withdraw' ? $locked->lastProposerId() === $actor->id : $locked->isTurnOf($actor);
            if (! $allowed) {
                throw new AuthorizationException($action === 'withdraw'
                    ? __('Only the person who made the latest proposal can withdraw it.')
                    : __('It is not your turn. Wait for the other side to answer.'));
            }

            // Accepting or countering needs the item to still be on the same terms. Declining or withdrawing never does.
            if (in_array($action, ['accept', 'counter'], true) && ! $locked->termsStillValid()) {
                $this->markUnavailable($locked);

                return [$locked, false];
            }

            $sequence = $locked->version + 1;
            $now = now();
            $changes = ['version' => $sequence, 'updated_at' => $now];

            switch ($action) {
                case 'counter':
                    $this->assertValidCounter($locked, $actor, (string) $unitPrice);
                    $this->appendEvent($locked, $sequence, $kind, $actor, $unitPrice, $responseToken);
                    $changes += [
                        'current_unit_price' => $unitPrice,
                        'status' => $locked->status === PriceOffer::STATUS_WAITING_SELLER ? PriceOffer::STATUS_WAITING_BUYER : PriceOffer::STATUS_WAITING_SELLER,
                    ];
                    break;

                case 'accept':
                    // The price comes from the saved latest proposal, never from the form.
                    $proposal = PriceOfferEvent::query()->where('price_offer_id', $locked->id)
                        ->whereIn('kind', [PriceOfferEvent::KIND_OFFER, PriceOfferEvent::KIND_COUNTER])
                        ->orderByDesc('sequence')->firstOrFail();
                    $price = (string) $proposal->unit_price;
                    $this->appendEvent($locked, $sequence, $kind, $actor, $price, $responseToken);
                    $changes += [
                        'status' => PriceOffer::STATUS_AGREED, 'open_slot' => null, 'closed_at' => $now,
                        'accepted_event_id' => $proposal->id, 'agreed_unit_price' => $price, 'agreed_at' => $now,
                    ];
                    break;

                default: // decline, withdraw
                    $this->appendEvent($locked, $sequence, $kind, $actor, null, $responseToken);
                    $changes += [
                        'status' => $action === 'decline' ? PriceOffer::STATUS_DECLINED : PriceOffer::STATUS_WITHDRAWN,
                        'open_slot' => null, 'closed_at' => $now,
                    ];
            }

            $locked->forceFill($changes)->save();

            return [$locked, true];
        });

        if (! $termsValid) {
            throw new NegotiationConflictException($locked, __('This item is no longer available on these terms. The negotiation was closed and its history is kept. You can make a new offer if the item still takes bulk offers.'));
        }

        return $locked;
    }

    /**
     * Read-only handoff for F5 (cart and orders), spec §15: the saved terms of an agreement, for its buyer only.
     * Anything else (another account, a thread that is not agreed, an F2 award id) is "not found".
     * F5 must still check current stock and sellability, and record this source id once, when it creates the order.
     *
     * @return array{source: string, source_id: int, item_kind: string, item_id: int, buyer_id: int, seller_id: int,
     *     item_name: string, quantity: string, unit_code: string, currency: string, agreed_unit_price: string, agreed_at: \DateTimeInterface}
     */
    public function acceptedForOrder(User $actor, int $offerId): array
    {
        $offer = PriceOffer::query()->whereKey($offerId)->where('buyer_id', $actor->id)
            ->where('status', PriceOffer::STATUS_AGREED)->first()
            ?? throw (new ModelNotFoundException)->setModel(PriceOffer::class, [$offerId]);

        return [
            'source' => 'f3_price_offer',
            'source_id' => $offer->id,
            'item_kind' => $offer->itemKind(),
            'item_id' => $offer->crop_listing_id ?? $offer->agricultural_product_id,
            'buyer_id' => $offer->buyer_id,
            'seller_id' => $offer->seller_id,
            'item_name' => $offer->item_name,
            'quantity' => (string) $offer->quantity,
            'unit_code' => $offer->unit_code,
            'currency' => $offer->currency,
            'agreed_unit_price' => (string) $offer->agreed_unit_price,
            'agreed_at' => $offer->agreed_at,
        ];
    }

    // ---- Rules --------------------------------------------------------------------------------------------

    /** Quantity between the public threshold and the stock (both included) and price between the private minimum and the listed price. */
    private function assertValidOpening(CropListing|AgriculturalProduct $item, string $quantity, string $unitPrice): void
    {
        $errors = [];
        $unit = $item->unitLabel();
        $qty = BigDecimal::of($quantity);

        if ($item->isCountedUnit() && ! $qty->getFractionalPart()->isZero()) {
            $errors['quantity'] = __('This item is counted in whole :unit. Remove the decimal part.', ['unit' => $unit]);
        } elseif ($qty->isLessThan((string) $item->bulk_min_quantity)) {
            $errors['quantity'] = __('Bulk offers start at :quantity :unit.', ['quantity' => $item->bulkMinQuantityForDisplay(), 'unit' => $unit]);
        } elseif ($qty->isGreaterThan($item->offerStock())) {
            $errors['quantity'] = __('Only :quantity :unit are available. Offer for that amount or less.',
                ['quantity' => CropListing::localiseDigits(CropListing::trimDecimal($item->offerStock())), 'unit' => $unit]);
        }

        if ($message = $this->priceProblem($item, $unitPrice, ownerIsAsking: false)) {
            $errors['unit_price'] = $message;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function assertValidCounter(PriceOffer $offer, User $actor, string $unitPrice): void
    {
        if (BigDecimal::of($unitPrice)->isEqualTo((string) $offer->current_unit_price)) {
            throw ValidationException::withMessages(['unit_price' => __('This is the price already on the table. To agree to it, choose Accept instead.')]);
        }

        if ($message = $this->priceProblem($offer->item(), $unitPrice, ownerIsAsking: $actor->id === $offer->seller_id)) {
            throw ValidationException::withMessages(['unit_price' => $message]);
        }
    }

    /**
     * The inclusive price range: private minimum <= price <= listed price. The listed price is public, so its message
     * names it. The minimum is private: the buyer's message is the same fixed sentence for every amount below it.
     */
    private function priceProblem(CropListing|AgriculturalProduct $item, string $unitPrice, bool $ownerIsAsking): ?string
    {
        $price = BigDecimal::of($unitPrice);

        if ($price->isGreaterThan($item->offerListedPrice())) {
            return __('Enter a price at or below the listed price of ৳:price per :unit.',
                ['price' => CropListing::localiseDigits(CropListing::trimDecimal($item->offerListedPrice())), 'unit' => $item->unitLabel()]);
        }
        if ($price->isLessThan((string) $item->bulk_min_unit_price)) {
            return $ownerIsAsking
                ? __('This is below your own lowest bulk price for this item. Counter with a higher price, or change your bulk settings first.')
                : __('This offer cannot be submitted. Try a different unit price.');
        }

        return null;
    }

    /**
     * The same opening form sent again: same item, quantity and price is a retry; anything else is an old form
     * re-used, so nothing is saved.
     */
    private function sameOpeningOrFail(PriceOffer $existing, CropListing|AgriculturalProduct|null $item, string $quantity, string $unitPrice): PriceOffer
    {
        $opening = PriceOfferEvent::query()->where('price_offer_id', $existing->id)->where('sequence', 1)->first();
        $sameItem = $item !== null && ($item instanceof CropListing
            ? $existing->crop_listing_id === $item->id
            : $existing->agricultural_product_id === $item->id);

        if ($sameItem && BigDecimal::of((string) $existing->quantity)->isEqualTo($quantity)
            && $opening && BigDecimal::of((string) $opening->unit_price)->isEqualTo($unitPrice)) {
            return $existing;
        }

        throw new NegotiationConflictException($existing, __('This form was already used to send :reference with different details. Nothing new was sent. Open the item again to make a new offer.', ['reference' => $existing->reference()]));
    }

    // ---- Writing --------------------------------------------------------------------------------------------

    /** The item's terms changed (or it was hidden, removed or sold short): close the thread, keep its history. */
    private function markUnavailable(PriceOffer $offer): void
    {
        $sequence = $offer->version + 1;
        $this->appendEvent($offer, $sequence, PriceOfferEvent::KIND_UNAVAILABLE, null, null, null);
        $offer->forceFill([
            'status' => PriceOffer::STATUS_UNAVAILABLE, 'open_slot' => null, 'closed_at' => now(), 'version' => $sequence,
        ])->save();
    }

    private function appendEvent(PriceOffer $offer, int $sequence, string $kind, ?User $actor, ?string $unitPrice, ?string $responseToken): PriceOfferEvent
    {
        $event = new PriceOfferEvent;
        $event->forceFill([
            'price_offer_id' => $offer->id,
            'sequence' => $sequence,
            'kind' => $kind,
            'actor_id' => $actor?->id,
            'unit_price' => $unitPrice,
            'response_token' => $responseToken,
        ])->save();

        return $event;
    }

    // ---- Locks and lookups ------------------------------------------------------------------------------------

    /**
     * Lock the item row until the transaction ends. Removed items are included (withTrashed), so a thread on a
     * removed item still locks the same row and can be closed. Null only if the row never existed.
     *
     * @param  class-string<CropListing|AgriculturalProduct>  $class
     */
    private function lockItemRow(string $class, int $id): CropListing|AgriculturalProduct|null
    {
        return $class::withTrashed()->whereKey($id)->lockForUpdate()->first();
    }

    private function itemRelation(CropListing|AgriculturalProduct $item): string
    {
        return $item instanceof CropListing ? 'cropListing' : 'agriculturalProduct';
    }
}
