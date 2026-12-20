<?php

namespace App\Models;

use App\Models\Concerns\HasBulkOfferTerms;
use Database\Factories\CropListingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One crop lot a farmer offers for sale (F1). Spec: docs/features/F1-crop-listings.md.
 *
 * Lifecycle: published <-> unpublished, and either can be removed (soft delete, deleted_at).
 * The writes (create, edit, publish, remove) go through App\Services\CropListingService,
 * which locks the row and checks `version` so two browser tabs cannot overwrite each other.
 *
 * F3: optional bulk offers. bulk_min_quantity is public; bulk_min_unit_price is the farmer's PRIVATE lowest price
 * per unit (hidden from toArray()/toJson() and printed only on the owner's pages). See HasBulkOfferTerms.
 */
class CropListing extends Model
{
    /** @use HasFactory<CropListingFactory> */
    use HasBulkOfferTerms, HasFactory, SoftDeletes;

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_UNPUBLISHED = 'unpublished';

    /** Trade units. Quantity and price always use the same unit; nothing is ever converted. */
    public const UNITS = ['kg', 'tonne', 'piece'];

    /** Delivery arrangements a farmer can accept. F4 (delivery cost) builds on these codes. */
    public const DELIVERY_METHODS = ['pickup', 'buyer_arranged', 'farmer_arranged', 'third_party'];

    /**
     * F2: the farmer's own sorting category, used by the quality filter. "sorted" describes handling,
     * never a certificate. Listings from before F2 are "unspecified"; nothing is guessed from the text.
     */
    public const QUALITY_GRADES = ['sorted', 'mixed', 'unspecified'];

    public const GRADE_UNSPECIFIED = 'unspecified';

    public const MIN_PHOTOS = 1;

    public const MAX_PHOTOS = 5;

    /** Largest quantity and price accepted (also enforced by CHECK constraints in the migration). */
    public const MAX_QUANTITY = '1000000';

    public const MAX_PRICE = '1000000';

    public const PER_PAGE = 12;

    /** F3: a change to any of these makes open negotiations on the old terms unavailable (terms_revision + 1). */
    public const BULK_TERM_FIELDS = ['price_per_unit', 'unit_code', 'bulk_min_quantity', 'bulk_min_unit_price', 'status'];

    /** "Today" for the harvest date rule is the Bangladesh calendar date. Timestamps stay in UTC. */
    public const TIMEZONE = 'Asia/Dhaka';

    /**
     * Only what the farmer types. farmer_id, status, published_at, version and submission_token are
     * set by CropListingService, so a form can never choose the owner, the status or the version.
     */
    protected $fillable = [
        'crop_name', 'quality_description', 'quality_grade', 'quantity', 'unit_code', 'price_per_unit',
        'harvest_date', 'district', 'public_area', 'delivery_notes', 'bulk_min_quantity', 'bulk_min_unit_price',
    ];

    /** F3: the private lowest bulk price never appears in toArray()/toJson(); the form token is internal. */
    protected $hidden = ['bulk_min_unit_price', 'submission_token'];

    /** A new listing is "Not specified" until the farmer chooses (the database has the same default). */
    protected $attributes = [
        'quality_grade' => self::GRADE_UNSPECIFIED,
    ];

    protected function casts(): array
    {
        return [
            // Decimal casts keep exact strings ("35.50"), never binary floating point.
            'quantity' => 'decimal:3',
            'price_per_unit' => 'decimal:2',
            'bulk_min_quantity' => 'decimal:3',
            'bulk_min_unit_price' => 'decimal:2',
            'harvest_date' => 'date',
            'published_at' => 'datetime',
            'version' => 'integer',
            'terms_revision' => 'integer',
        ];
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'farmer_id');
    }

    /** All photos, cover first. */
    public function photos(): HasMany
    {
        return $this->hasMany(CropListingPhoto::class)->orderBy('position');
    }

    /** The cover: the photo with the lowest position. Eager-load it on lists to avoid one query per card. */
    public function coverPhoto(): HasOne
    {
        return $this->hasOne(CropListingPhoto::class)->oldestOfMany('position');
    }

    public function deliveryOptions(): HasMany
    {
        return $this->hasMany(CropListingDeliveryOption::class)->orderBy('id');
    }

    /** Listings anyone can see on the marketplace. Removed ones are already excluded by SoftDeletes. */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', self::STATUS_PUBLISHED);
    }

    /**
     * F2 marketplace search. All filters are optional and combine with AND. Crop name and area are matched as
     * plain text: a typed % or _ is a normal character, not a wildcard. Price bounds are inclusive and only
     * arrive together with a unit (SearchCropsRequest), because a price per kg and a price per tonne differ.
     *
     * @param  array{q?: string, area?: string, quality?: string, unit?: string, min_price?: string, max_price?: string}  $filters
     */
    public function scopeSearch(Builder $query, array $filters): void
    {
        $like = fn (string $text) => '%'.addcslashes($text, '\\%_').'%';

        $query
            ->when($filters['q'] ?? null, fn (Builder $query, string $q) => $query->where('crop_name', 'like', $like($q)))
            ->when($filters['area'] ?? null, fn (Builder $query, string $area) => $query->where('public_area', 'like', $like($area)))
            ->when($filters['quality'] ?? null, fn (Builder $query, string $grade) => $query->where('quality_grade', $grade))
            ->when($filters['unit'] ?? null, fn (Builder $query, string $unit) => $query->where('unit_code', $unit))
            ->when($filters['min_price'] ?? null, fn (Builder $query, string $min) => $query->where('price_per_unit', '>=', $min))
            ->when($filters['max_price'] ?? null, fn (Builder $query, string $max) => $query->where('price_per_unit', '<=', $max));
    }

    /**
     * F2: the farmer's own lots that can fill a bulk request on their own: published (and not removed), the same
     * unit, at least the whole quantity, the requested delivery arrangement, and the wanted grade if one was asked.
     * Used for the lot picker on the request page AND, under a row lock, when the offer is saved and when the
     * buyer selects it, so the three places can never disagree.
     */
    public function scopeEligibleFor(Builder $query, BulkRequest $request, User $farmer): void
    {
        $query->where('farmer_id', $farmer->id)
            ->where('status', self::STATUS_PUBLISHED)
            ->where('unit_code', $request->unit_code)
            ->where('quantity', '>=', $request->quantity)
            ->whereHas('deliveryOptions', fn (Builder $options) => $options->where('method', $request->delivery_method))
            ->when($request->wanted_grade, fn (Builder $query, string $grade) => $query->where('quality_grade', $grade));
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    // ---- F3: the answers NegotiationService needs (same method names on AgriculturalProduct) --------------

    public function offerOwnerId(): int
    {
        return $this->farmer_id;
    }

    public function offerTitle(): string
    {
        return $this->crop_name;
    }

    /** The public price per unit, as an exact decimal string. */
    public function offerListedPrice(): string
    {
        return (string) $this->price_per_unit;
    }

    /** The quantity on offer right now, as an exact decimal string. */
    public function offerStock(): string
    {
        return (string) $this->quantity;
    }

    /** Pieces are counted, so an offer must be for a whole number of them. */
    public function isCountedUnit(): bool
    {
        return $this->unit_code === 'piece';
    }

    public function publicUrl(): string
    {
        return route('marketplace.show', $this);
    }

    /** "50" instead of "50.000", Bangla digits on Bangla pages. Null when bulk offers are off. */
    public function bulkMinQuantityForDisplay(): ?string
    {
        return $this->bulk_min_quantity === null ? null : self::localiseDigits(self::trimDecimal((string) $this->bulk_min_quantity));
    }

    /** Today's date in Bangladesh, as YYYY-MM-DD. */
    public static function today(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    /** @return array<string, string> code => label, for the unit select box */
    public static function unitLabels(): array
    {
        return [
            'kg' => __('Kilogram (kg)'),
            'tonne' => __('Tonne'),
            'piece' => __('Piece'),
        ];
    }

    /** Short unit name after a number or price: "250 kg", "৳ 35 /kg". */
    public static function unitShortLabel(string $code): string
    {
        return match ($code) {
            'kg' => __('kg'),
            'tonne' => __('tonne'),
            'piece' => __('piece'),
            default => $code,
        };
    }

    /** @return array<string, string> code => label, for the delivery checkboxes and the listing pages */
    public static function deliveryLabels(): array
    {
        return [
            'pickup' => __('Buyer pickup'),
            'buyer_arranged' => __('Buyer arranges transport'),
            'farmer_arranged' => __('Farmer can arrange delivery'),
            'third_party' => __('Third-party delivery'),
        ];
    }

    /** @return array<string, string> code => label, for the quality select box and the quality filter */
    public static function qualityGradeLabels(): array
    {
        return [
            'sorted' => __('Sorted lot'),
            'mixed' => __('Mixed lot'),
            'unspecified' => __('Not specified'),
        ];
    }

    public function qualityGradeLabel(): string
    {
        return self::qualityGradeLabels()[$this->quality_grade] ?? $this->quality_grade;
    }

    public function unitLabel(): string
    {
        return self::unitShortLabel($this->unit_code);
    }

    /** @return list<string> the selected delivery codes */
    public function deliveryMethods(): array
    {
        return $this->deliveryOptions->pluck('method')->all();
    }

    /**
     * The quantity for people: "250" instead of "250.000", "12.5" instead of "12.500",
     * with Bangla digits on Bangla pages. Works on the exact decimal string, never a float.
     */
    public function quantityForDisplay(): string
    {
        return self::localiseDigits(self::trimDecimal((string) $this->quantity));
    }

    /** "250.000" -> "250", "12.500" -> "12.5". Input is a plain decimal string from the database. */
    public static function trimDecimal(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    public static function localiseDigits(string $value): string
    {
        return app()->getLocale() === 'bn' ? strtr($value, array_combine(str_split('0123456789'), self::BANGLA_DIGITS)) : $value;
    }

    /** ০ to ৯. Also used by the Form Requests to turn Bangla digits typed by a farmer into 0–9. */
    public const BANGLA_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
}
