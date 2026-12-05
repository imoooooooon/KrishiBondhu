<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Database\Factories\BidFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A farmer's offer on a bulk request (F2). The farmer offers ONE of their published crop listings for the
 * WHOLE requested quantity, at a price per requested unit. Quantity, unit and delivery come from the request,
 * so every offer on a request is directly comparable. Offers are final: there is no edit or withdraw in Sprint 2.
 *
 * The outcome is never stored on the bid. It is worked out from the request and its award (outcome()),
 * so selecting one offer never has to update all the others.
 */
class Bid extends Model
{
    /** @use HasFactory<BidFactory> */
    use HasFactory;

    public const OUTCOME_PENDING = 'pending';

    public const OUTCOME_SELECTED = 'selected';

    public const OUTCOME_NOT_SELECTED = 'not_selected';

    public const OUTCOME_CLOSED = 'closed';

    public const OUTCOME_EXPIRED = 'expired';

    /** Only what the farmer types. Everything else is set by BulkRequestService from the locked rows. */
    protected $fillable = ['unit_price', 'available_on', 'note'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'available_on' => 'date',
            'listing_version' => 'integer',
        ];
    }

    public function bulkRequest(): BelongsTo
    {
        return $this->belongsTo(BulkRequest::class);
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'farmer_id');
    }

    /** The offered lot, also when the farmer has removed it since (the offer history must still resolve). */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(CropListing::class, 'crop_listing_id')->withTrashed();
    }

    public function scopeSentBy(Builder $query, User $farmer): void
    {
        $query->where('farmer_id', $farmer->id);
    }

    /** "Offer #42": how the buyer and the farmer refer to the same offer without sharing contact details. */
    public function reference(): string
    {
        return __('Offer #:id', ['id' => CropListing::localiseDigits((string) $this->id)]);
    }

    /** Needs bulkRequest and bulkRequest.award loaded. */
    public function outcome(): string
    {
        $request = $this->bulkRequest;

        return match ($request->effectiveStatus()) {
            BulkRequest::STATUS_AWARDED => $request->award?->bid_id === $this->id ? self::OUTCOME_SELECTED : self::OUTCOME_NOT_SELECTED,
            BulkRequest::STATUS_CLOSED => self::OUTCOME_CLOSED,
            BulkRequest::STATUS_EXPIRED => self::OUTCOME_EXPIRED,
            default => self::OUTCOME_PENDING,
        };
    }

    /**
     * Can the buyer still select this offer? The lot must still be published, unchanged since the offer was sent
     * (same version, so the farmer has not edited price, quantity or delivery since), and still fill the request.
     * Needs listing (with deliveryOptions) loaded. The service checks the same thing again under a row lock.
     */
    public function lotIsStillAvailable(BulkRequest $request): bool
    {
        $listing = $this->listing;

        return $listing !== null
            && ! $listing->trashed()
            && $listing->isPublished()
            && $listing->version === $this->listing_version
            && $listing->unit_code === $request->unit_code
            && BigDecimal::of((string) $listing->quantity)->isGreaterThanOrEqualTo((string) $request->quantity)
            && in_array($request->delivery_method, $listing->deliveryMethods(), true)
            && ($request->wanted_grade === null || $listing->quality_grade === $request->wanted_grade);
    }

    public function availableOnForDisplay(): string
    {
        return CropListing::localiseDigits($this->available_on->translatedFormat('j M Y'));
    }
}
