<?php

namespace App\Models;

use Database\Factories\SpecialProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A special product (an addition to F11, issue #71): something unusual a market price contributor saw at a market,
 * such as a 30 kg hilsa at Mawa Ghat or camel meat at ৳5,000 a kg. It is "breaking news" on the landing page for
 * BREAKING_DAYS days, counting the day it was seen, and keeps its own public page afterwards.
 * Spec: docs/features/F11-market-price-tracking.md (special products).
 *
 * - The contributor writes a short headline (in Bangla or English) and names the product; item_code optionally links
 *   it to an F11 product, so its page can show the usual price there.
 * - The photo is optional, re-encoded and stored privately (F1's CropListingPhotoService), sent by
 *   SpecialProductPhotoController.
 * - The contributor may correct or withdraw it for CORRECTION_DAYS days. Withdrawn = soft deleted with a reason:
 *   hidden everywhere, kept in the database. The contributor's name is never shown publicly.
 * Writes go through App\Services\SpecialProductService.
 */
class SpecialProduct extends Model
{
    /** @use HasFactory<SpecialProductFactory> */
    use HasFactory, SoftDeletes;

    /** How a special product is sold. Also the special_products_unit_check CHECK constraint. */
    public const UNITS = ['kg', 'piece', 'litre', 'dozen'];

    /** Largest price per unit: 10 crore taka. Also a CHECK constraint. */
    public const MAX_PRICE = '100000000';

    /** Breaking news for this many days: the day it was seen and the two days after. */
    public const BREAKING_DAYS = 3;

    /** Correct or withdraw it for this many days after recording it. */
    public const CORRECTION_DAYS = 7;

    /** At most this many special products per contributor per day (Dhaka time): news stays special. */
    public const DAILY_LIMIT = 10;

    public const PER_PAGE = 15;

    /** At most this many special products in a strip on the market prices page or a market's page. */
    public const SHOWN_LIMIT = 6;

    /** The landing page slider shows at most this many. */
    public const SLIDER_LIMIT = 8;

    /** A market's page shows its special products of this many days. */
    public const MARKET_PAGE_DAYS = 30;

    public const PHOTO_DIRECTORY = 'special-product-photos';

    /** contributor_id, version and the photo columns are set by SpecialProductService, never by a form. */
    protected $fillable = ['market_id', 'title', 'product_name', 'item_code', 'unit_price', 'unit', 'seen_on', 'story'];

    /** Never in toArray()/toJson(): who recorded it and where the private files are stay internal. */
    protected $hidden = ['contributor_id', 'submission_token', 'photo_path', 'photo_thumbnail_path', 'withdrawal_reason'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2', // exact string, never a float
            'seen_on' => 'date',
            'version' => 'integer',
            'photo_width' => 'integer',
            'photo_height' => 'integer',
        ];
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }

    public function contributor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contributor_id');
    }

    /** Seen today or in the last BREAKING_DAYS - 1 days (Dhaka calendar), newest first. Withdrawn ones are excluded by SoftDeletes. */
    public function scopeBreaking(Builder $query): void
    {
        $this->scopeSeenWithin($query, self::BREAKING_DAYS);
    }

    /** Seen in the last $days days (today included), newest first. Withdrawn ones are excluded by SoftDeletes. */
    public function scopeSeenWithin(Builder $query, int $days): void
    {
        $query->where('seen_on', '>=', Carbon::parse(MarketPrice::today())->subDays($days - 1)->toDateString())
            ->orderByDesc('seen_on')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function scopeAtMarket(Builder $query, int $marketId): void
    {
        $query->where('market_id', $marketId);
    }

    public function scopeRecordedBy(Builder $query, User $contributor): void
    {
        $query->where('contributor_id', $contributor->id);
    }

    /** The first day that still counts as breaking, as YYYY-MM-DD. */
    public static function breakingSince(): string
    {
        return Carbon::parse(MarketPrice::today())->subDays(self::BREAKING_DAYS - 1)->toDateString();
    }

    /** Yesterday in Bangladesh, as YYYY-MM-DD: the earliest day a new special product may be seen on. */
    public static function yesterday(): string
    {
        return Carbon::parse(MarketPrice::today())->subDay()->toDateString();
    }

    /** How many special products this contributor recorded today (Dhaka day), withdrawn ones included. */
    public static function recordedTodayBy(User $contributor): int
    {
        $startOfDay = Carbon::now(MarketPrice::TIMEZONE)->startOfDay()->utc();

        return self::withTrashed()->recordedBy($contributor)->where('created_at', '>=', $startOfDay)->count();
    }

    /** @return array<string, string> unit => label, in the page language */
    public static function unitLabels(): array
    {
        return ['kg' => __('kg'), 'piece' => __('piece'), 'litre' => __('litre'), 'dozen' => __('dozen')];
    }

    public function unitLabel(): string
    {
        return self::unitLabels()[$this->unit] ?? $this->unit;
    }

    public function isBreaking(): bool
    {
        return $this->seen_on !== null && $this->seen_on->toDateString() >= self::breakingSince();
    }

    public function canStillChange(): bool
    {
        return $this->created_at !== null && $this->created_at->greaterThanOrEqualTo(now()->subDays(self::CORRECTION_DAYS));
    }

    /** The F11 product group (fish, meat …) when the product is linked to one, otherwise null. */
    public function group(): ?string
    {
        return MarketPrice::ITEMS[$this->item_code ?? ''][0] ?? null;
    }

    public function hasPhoto(): bool
    {
        return $this->photo_path !== null;
    }

    /** The photo route, or null when there is no photo. */
    public function photoUrl(string $variant = 'display'): ?string
    {
        return $this->hasPhoto() ? route('special-products.photo', ['special' => $this->id, 'variant' => $variant]) : null;
    }

    /** @return list<string> both stored files, for cleanup */
    public function photoPaths(): array
    {
        return $this->hasPhoto() ? [$this->photo_path, $this->photo_thumbnail_path] : [];
    }

    /** "6 Dec 2026", with Bangla digits on Bangla pages. */
    public function seenOnForDisplay(): string
    {
        return CropListing::localiseDigits($this->seen_on->translatedFormat('j M Y'));
    }
}
