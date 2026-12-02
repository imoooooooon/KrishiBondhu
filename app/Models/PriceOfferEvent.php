<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a negotiation's timeline (F3). Append-only: rows are inserted by NegotiationService and never
 * updated or deleted. Proposals (offer, counter) store their author and the exact price per unit; "accept" also
 * stores the accepted price. "unavailable" is written by the system (no actor) when the item's terms changed.
 */
class PriceOfferEvent extends Model
{
    public const KIND_OFFER = 'offer';

    public const KIND_COUNTER = 'counter';

    public const KIND_ACCEPT = 'accept';

    public const KIND_DECLINE = 'decline';

    public const KIND_WITHDRAW = 'withdraw';

    public const KIND_UNAVAILABLE = 'unavailable';

    /** Only created_at: an event never changes after it is written. */
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'sequence' => 'integer',
        ];
    }

    public function priceOffer(): BelongsTo
    {
        return $this->belongsTo(PriceOffer::class);
    }

    public function isProposal(): bool
    {
        return in_array($this->kind, [self::KIND_OFFER, self::KIND_COUNTER], true);
    }

    /** "Buyer offered", "You countered", … from the viewer's side. Parties are described by role, never by name. */
    public function describeFor(User $viewer, PriceOffer $offer): string
    {
        $you = $this->actor_id !== null && $this->actor_id === $viewer->id;
        $party = $this->actor_id === $offer->buyer_id ? __('The buyer') : ($offer->itemKind() === PriceOffer::KIND_CROP ? __('The farmer') : __('The seller'));

        return match ($this->kind) {
            self::KIND_OFFER => $you ? __('You offered') : __(':party offered', ['party' => $party]),
            self::KIND_COUNTER => $you ? __('You sent a counteroffer') : __(':party sent a counteroffer', ['party' => $party]),
            self::KIND_ACCEPT => $you ? __('You accepted') : __(':party accepted', ['party' => $party]),
            self::KIND_DECLINE => $you ? __('You declined') : __(':party declined', ['party' => $party]),
            self::KIND_WITHDRAW => $you ? __('You withdrew your proposal') : __(':party withdrew their proposal', ['party' => $party]),
            default => __('Closed: the item is no longer available on these terms'),
        };
    }
}
