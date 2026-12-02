<?php

namespace App\Services;

use App\Exceptions\BulkRequestConflictException;
use App\Models\Bid;
use App\Models\BulkRequest;
use App\Models\BulkRequestAward;
use App\Models\CropListing;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every write in the bulk request workflow (F2 spec §13). Controllers call this after the policy and the
 * Form Request have checked who is asking and what they sent.
 *
 * The pattern used in every method:
 *  1. Start a transaction and lock the REQUEST row first (SELECT ... FOR UPDATE). Two people acting on the
 *     same request at the same moment now take turns, so two offers can never both be selected.
 *  2. When a crop listing is involved, lock it SECOND (always the same order, so two transactions cannot
 *     wait for each other forever) and re-check that it can still fill the request.
 *  3. Check the state (open, not expired, version) on the locked row, then write and add 1 to the version.
 *  4. If anything fails, the transaction rolls back: an award without the "awarded" status cannot exist.
 *
 * Stock is never changed here. Selecting an offer records the agreed terms; F5 (orders) will later reserve stock.
 */
class BulkRequestService
{
    /** Fields compared when the same "Post request" form arrives twice. */
    private const TERMS = ['crop_name', 'quantity', 'unit_code', 'wanted_grade', 'target_price', 'public_area', 'delivery_method', 'needed_by', 'notes'];

    /**
     * Post a request. Returns the request and whether THIS call created it (false = the same form was already
     * submitted, e.g. a double tap or a retry on a bad connection).
     *
     * @param  array<string, mixed>  $fields  validated BulkRequest fields
     * @return array{0: BulkRequest, 1: bool}
     */
    public function post(User $buyer, array $fields, string $submissionToken): array
    {
        $existing = $this->findRequestBySubmission($buyer, $submissionToken);
        if ($existing) {
            return [$this->sameTermsOrFail($existing, $fields), false];
        }

        try {
            $request = DB::transaction(function () use ($buyer, $fields, $submissionToken) {
                $request = new BulkRequest($fields);
                $request->buyer_id = $buyer->id;
                $request->status = BulkRequest::STATUS_OPEN;
                $request->version = 1;
                $request->submission_token = $submissionToken;
                $request->save();

                return $request;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two copies of the same form raced past the check above; the unique key let only one in.
            $winner = $this->findRequestBySubmission($buyer, $submissionToken);
            if ($winner) {
                return [$this->sameTermsOrFail($winner, $fields), false];
            }

            throw $e;
        }

        return [$request, true];
    }

    /**
     * A farmer offers one of their lots for the whole request. Returns the offer and whether THIS call created it.
     *
     * @param  array{crop_listing_id: int, unit_price: string, available_on: string, note: ?string}  $fields
     * @return array{0: Bid, 1: bool}
     */
    public function submitBid(User $farmer, BulkRequest $request, array $fields, string $submissionToken): array
    {
        try {
            return DB::transaction(function () use ($farmer, $request, $fields, $submissionToken) {
                $locked = $this->lock($request);

                // A retry of an offer that was already saved gets its original result, even if the request
                // has been closed since: the farmer's phone simply did not receive the first answer.
                $replay = Bid::query()->sentBy($farmer)->where('submission_token', $submissionToken)->first();
                if ($replay) {
                    if ($replay->bulk_request_id !== $locked->id) {
                        throw ValidationException::withMessages(['offer' => __('This form was already used for another offer. Open the request again.')]);
                    }

                    return [$replay, false];
                }

                if ($locked->isOwnedBy($farmer)) {
                    throw new AuthorizationException(__('You cannot send an offer on your own request.'));
                }
                if (! $locked->isAcceptingOffers()) {
                    throw new BulkRequestConflictException($locked, $this->notOpenReason($locked));
                }
                if (Bid::query()->where('bulk_request_id', $locked->id)->sentBy($farmer)->exists()) {
                    throw ValidationException::withMessages(['offer' => __('You already sent an offer on this request. Offers are final.')]);
                }

                // The chosen lot must be the farmer's own and still able to fill the request, checked on the locked row.
                $listing = CropListing::query()
                    ->whereKey($fields['crop_listing_id'])
                    ->eligibleFor($locked, $farmer)
                    ->lockForUpdate()
                    ->first();
                if (! $listing) {
                    throw ValidationException::withMessages(['crop_listing_id' => __('Choose one of your published lots that can fill this request.')]);
                }

                $bid = new Bid([
                    'unit_price' => $fields['unit_price'],
                    'available_on' => $fields['available_on'],
                    'note' => $fields['note'] ?? null,
                ]);
                $bid->bulk_request_id = $locked->id;
                $bid->farmer_id = $farmer->id;
                $bid->crop_listing_id = $listing->id;
                $bid->listing_version = $listing->version;
                $bid->offered_crop_name = $listing->crop_name;
                $bid->submission_token = $submissionToken;
                $bid->save();

                // The buyer's comparison page is now out of date: a selection made from it must be refused.
                $locked->version = $locked->version + 1;
                $locked->save();

                return [$bid, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same farmer's second tap raced the first one.
            $winner = Bid::query()->sentBy($farmer)->where('submission_token', $submissionToken)->first();
            if ($winner) {
                return [$winner, false];
            }

            throw ValidationException::withMessages(['offer' => __('You already sent an offer on this request. Offers are final.')]);
        }
    }

    /** The buyer closes an open request without selecting an offer. Closing twice is harmless. */
    public function close(User $buyer, BulkRequest $request, int $version): BulkRequest
    {
        return DB::transaction(function () use ($buyer, $request, $version) {
            $locked = $this->lockOwned($buyer, $request);

            if ($locked->status === BulkRequest::STATUS_CLOSED) {
                return $locked; // a retry after a lost response: already done
            }
            if (! $locked->isAcceptingOffers()) {
                throw new BulkRequestConflictException($locked, $this->notOpenReason($locked));
            }
            if ($locked->version !== $version) {
                throw new BulkRequestConflictException($locked, __('This request changed after you opened the page (for example, a new offer arrived). Check it again before closing.'));
            }

            $locked->status = BulkRequest::STATUS_CLOSED;
            $locked->closed_at = now();
            $locked->version = $locked->version + 1;
            $locked->save();

            return $locked;
        });
    }

    /**
     * The buyer selects one offer. Creates the permanent award with the agreed terms and marks the request
     * awarded, both or neither. Selecting the same offer again returns the existing award.
     */
    public function accept(User $buyer, BulkRequest $request, Bid $bid, int $version): BulkRequestAward
    {
        return DB::transaction(function () use ($buyer, $request, $bid, $version) {
            $locked = $this->lockOwned($buyer, $request);

            if ($bid->bulk_request_id !== $locked->id) {
                throw (new ModelNotFoundException)->setModel(Bid::class, [$bid->id]);
            }

            $existing = BulkRequestAward::query()->whereKey($locked->id)->first();
            if ($existing) {
                if ($existing->bid_id === $bid->id) {
                    return $existing; // the same selection sent again: no second award
                }

                throw new BulkRequestConflictException($locked, __('You already selected another offer for this request. A request has one selected offer.'));
            }
            if (! $locked->isAcceptingOffers()) {
                throw new BulkRequestConflictException($locked, $this->notOpenReason($locked));
            }
            if ($locked->version !== $version) {
                throw new BulkRequestConflictException($locked, __('This request changed after you opened the page (for example, a new offer arrived). Compare the offers again before selecting.'));
            }

            // Lock the offered lot after the request (same order everywhere) and check it again.
            $listing = CropListing::withTrashed()->whereKey($bid->crop_listing_id)->lockForUpdate()->first();
            $bid->setRelation('listing', $listing?->load('deliveryOptions'));
            if (! $bid->lotIsStillAvailable($locked)) {
                throw new BulkRequestConflictException($locked, __(':offer can no longer be selected: its crop lot was changed, hidden or removed after the offer was sent. You can select another offer.', ['offer' => $bid->reference()]));
            }

            $award = new BulkRequestAward;
            $award->bulk_request_id = $locked->id;
            $award->bid_id = $bid->id;
            $award->crop_name = $bid->offered_crop_name;
            $award->quantity = $locked->quantity;
            $award->unit_code = $locked->unit_code;
            $award->agreed_unit_price = $bid->unit_price;
            $award->delivery_method = $locked->delivery_method;
            $award->delivery_area = $locked->public_area;
            $award->available_on = $bid->available_on;
            $award->selected_at = now();
            $award->save();

            $locked->status = BulkRequest::STATUS_AWARDED;
            $locked->version = $locked->version + 1;
            $locked->save();

            return $award;
        });
    }

    /** Lock the request row until the transaction ends. A request that vanished is "not found". */
    private function lock(BulkRequest $request): BulkRequest
    {
        return BulkRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Lock, and check ownership before anything else, so a stranger learns nothing about the request's state. */
    private function lockOwned(User $buyer, BulkRequest $request): BulkRequest
    {
        $locked = $this->lock($request);
        if (! $locked->isOwnedBy($buyer)) {
            throw (new ModelNotFoundException)->setModel(BulkRequest::class, [$request->id]);
        }

        return $locked;
    }

    private function notOpenReason(BulkRequest $request): string
    {
        return match ($request->effectiveStatus()) {
            BulkRequest::STATUS_AWARDED => __('An offer has already been selected for this request.'),
            BulkRequest::STATUS_CLOSED => __('This request was closed by the buyer.'),
            default => __('This request expired after :date. It no longer takes offers or selections.', ['date' => $request->neededByForDisplay()]),
        };
    }

    private function findRequestBySubmission(User $buyer, string $submissionToken): ?BulkRequest
    {
        return BulkRequest::query()->ownedBy($buyer)->where('submission_token', $submissionToken)->first();
    }

    /**
     * The same form token with the same answers is a retry; with different answers it is a mistake
     * (an old form re-used), so nothing is saved and the buyer is told.
     */
    private function sameTermsOrFail(BulkRequest $existing, array $fields): BulkRequest
    {
        $fresh = new BulkRequest($fields);
        foreach (self::TERMS as $key) {
            $a = $existing->getAttribute($key);
            $b = $fresh->getAttribute($key);
            $same = match ($key) {
                'quantity', 'target_price' => ($a === null || $b === null) ? $a === $b : BigDecimal::of((string) $a)->isEqualTo((string) $b),
                'needed_by' => $a?->toDateString() === $b?->toDateString(),
                default => $a === $b,
            };
            if (! $same) {
                throw ValidationException::withMessages(['submission_token' => __('This form was already used to post :reference with different details. Open “Post a bulk request” again to post a new one.', ['reference' => $existing->reference()])]);
            }
        }

        return $existing;
    }
}
