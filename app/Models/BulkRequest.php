<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\BulkRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A buyer's bulk request (F2): "I need 500 kg of sorted potatoes delivered to this area by this date."
 * Farmers answer with one offer each (Bid); the buyer selects one (BulkRequestAward) or closes the request.
 * Spec: docs/features/F2-crop-search-and-bulk-requests.md.
 *
 * Stored status: open, closed or awarded. "Expired" is worked out, never stored: an open request whose
 * needed_by date is before today in Bangladesh. needed_by is also the last day farmers can send offers.
 * All writes go through App\Services\BulkRequestService (row lock + version check).
 */
class BulkRequest extends Model
{
    /** @use HasFactory<BulkRequestFactory> */
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_AWARDED = 'awarded';

    /** Worked out from an open request whose needed_by date has passed. Never stored. */
    public const STATUS_EXPIRED = 'expired';

    /** A buyer can ask for a sorted or a mixed lot; null means any quality. */
    public const WANTED_GRADES = ['sorted', 'mixed'];

    public const PER_PAGE = 12;

    /** How far ahead needed_by may be. A sanity limit against typing errors such as 2062. */
    public const MAX_DAYS_AHEAD = 365;

    /**
     * Only the buyer's own answers. buyer_id, status, closed_at, version and submission_token are set by
     * BulkRequestService, so a form can never choose the owner or the outcome.
     */
    protected $fillable = [
        'crop_name', 'quantity', 'unit_code', 'wanted_grade', 'target_price',
        'public_area', 'delivery_method', 'needed_by', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'target_price' => 'decimal:2',
            'needed_by' => 'date',
            'closed_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /** The farmers' offers. Only the buyer may see them all (BulkRequestPolicy). */
    public function bids(): HasMany
    {
        return $this->hasMany(Bid::class);
    }

    public function award(): HasOne
    {
        return $this->hasOne(BulkRequestAward::class);
    }

    /** Requests this user posted. */
    public function scopeOwnedBy(Builder $query, User $buyer): void
    {
        $query->where('buyer_id', $buyer->id);
    }

    /**
     * Still taking offers: stored as open and needed_by is today or later in Bangladesh.
     * The same date rule is used by isAcceptingOffers() and by the service under the row lock.
     */
    public function scopeAcceptingOffers(Builder $query): void
    {
        $query->where('status', self::STATUS_OPEN)->whereDate('needed_by', '>=', CropListing::today());
    }

    /** The Open requests board for a farmer: other people's requests that still take offers, soonest first. */
    public function scopeBoardFor(Builder $query, User $farmer): void
    {
        $query->acceptingOffers()->where('buyer_id', '<>', $farmer->id)->orderBy('needed_by')->orderBy('id');
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $user->id === $this->buyer_id;
    }

    public function isAcceptingOffers(): bool
    {
        return $this->status === self::STATUS_OPEN && $this->needed_by->toDateString() >= CropListing::today();
    }

    /** open | closed | awarded | expired. A closed or awarded request stays so even after its date. */
    public function effectiveStatus(): string
    {
        if ($this->status === self::STATUS_OPEN && ! $this->isAcceptingOffers()) {
            return self::STATUS_EXPIRED;
        }

        return $this->status;
    }

    /** Short reference people can say on the phone: "Request #12". */
    public function reference(): string
    {
        return __('Request #:id', ['id' => CropListing::localiseDigits((string) $this->id)]);
    }

    public function unitLabel(): string
    {
        return CropListing::unitShortLabel($this->unit_code);
    }

    public function quantityForDisplay(): string
    {
        return CropListing::localiseDigits(CropListing::trimDecimal((string) $this->quantity));
    }

    public function deliveryLabel(): string
    {
        return CropListing::deliveryLabels()[$this->delivery_method] ?? $this->delivery_method;
    }

    public function wantedGradeLabel(): string
    {
        return $this->wanted_grade === null ? __('Any quality') : CropListing::qualityGradeLabels()[$this->wanted_grade];
    }

    public function neededByForDisplay(): string
    {
        return CropListing::localiseDigits($this->needed_by->translatedFormat('j M Y'));
    }

    /**
     * The crop subtotal for the whole quantity at a price per unit: exact decimal maths, rounded to the
     * poisha (2 places, half up) only after multiplying. Never a float. Fees and delivery are not included.
     */
    public function subtotalAt(string $unitPrice): string
    {
        return (string) BigDecimal::of((string) $this->quantity)->multipliedBy($unitPrice)->toScale(2, RoundingMode::HALF_UP);
    }

    /** @return array<string, string> code => label for the "wanted quality" select (empty = any quality) */
    public static function wantedGradeLabels(): array
    {
        return array_intersect_key(CropListing::qualityGradeLabels(), array_flip(self::WANTED_GRADES));
    }
}
