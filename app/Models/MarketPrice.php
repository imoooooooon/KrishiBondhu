<?php

namespace App\Models;

use Database\Factories\MarketPriceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One price observation (F11): a contributor saw this price for one unit of a farm product at a market on a day.
 * Spec: docs/features/F11-market-price-tracking.md.
 *
 * Items cover everything farmers sell: grains, vegetables, fish, meat, poultry, eggs, milk and oil. Each item has a
 * fixed unit (kg, litre or dozen), so unit_price is "taka per kg", "per litre" or "per dozen" depending on the item.
 *
 * History is kept: a new price is a new row and rows are never erased. A contributor may correct (price and note) or
 * withdraw their own entry within CORRECTION_DAYS: corrections are logged in market_price_revisions, and a withdrawn
 * entry is soft-deleted (deleted_at + withdrawal_reason), so it disappears from every page but stays in the database.
 * Only vegetables and fish change during the day, so only their actual prices belong to a session (morning, afternoon,
 * evening). Every other product has one price per day (session "all_day"). An estimate is the contributor's guess for
 * tomorrow (session "all_day", is_estimate = true) and is never shown as an actual price.
 * Writes go through App\Services\MarketPriceService.
 */
class MarketPrice extends Model
{
    /** @use HasFactory<MarketPriceFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Every item whose price is tracked: code => [group, unit]. Order = the order in the item list.
     * The same codes are enforced by the market_prices_item_check CHECK constraint (add both together).
     */
    public const ITEMS = [
        'rice_coarse' => ['grain', 'kg'], 'rice_medium' => ['grain', 'kg'], 'rice_fine' => ['grain', 'kg'],
        'wheat' => ['grain', 'kg'], 'maize' => ['grain', 'kg'], 'lentil' => ['grain', 'kg'],
        'potato' => ['vegetable', 'kg'], 'onion' => ['vegetable', 'kg'], 'garlic' => ['vegetable', 'kg'],
        'ginger' => ['vegetable', 'kg'], 'green_chilli' => ['vegetable', 'kg'], 'tomato' => ['vegetable', 'kg'],
        'brinjal' => ['vegetable', 'kg'], 'pumpkin' => ['vegetable', 'kg'], 'cucumber' => ['vegetable', 'kg'],
        'cauliflower' => ['vegetable', 'kg'], 'cabbage' => ['vegetable', 'kg'],
        'fish_rui' => ['fish', 'kg'], 'fish_katla' => ['fish', 'kg'], 'fish_pangas' => ['fish', 'kg'],
        'fish_tilapia' => ['fish', 'kg'], 'fish_hilsa' => ['fish', 'kg'], 'fish_prawn' => ['fish', 'kg'],
        'beef' => ['meat', 'kg'], 'mutton' => ['meat', 'kg'],
        'chicken_broiler' => ['poultry', 'kg'], 'chicken_sonali' => ['poultry', 'kg'],
        'chicken_deshi' => ['poultry', 'kg'], 'duck' => ['poultry', 'kg'],
        'egg_chicken' => ['egg', 'dozen'], 'egg_duck' => ['egg', 'dozen'],
        'milk_cow' => ['dairy', 'litre'],
        'oil_mustard' => ['oil', 'litre'], 'oil_soybean' => ['oil', 'litre'],
    ];

    /** Common ways to type each product's Bangla name in English letters. Only used to search the product list. */
    public const ITEM_SPELLINGS = [
        'rice_coarse' => 'mota chal chaul', 'rice_medium' => 'majhari chal chaul', 'rice_fine' => 'shoru soru chikon chal chaul',
        'wheat' => 'gom', 'maize' => 'bhutta vutta corn', 'lentil' => 'moshur mosur dal daal',
        'potato' => 'alu aloo', 'onion' => 'peyaj piyaj peaj piaj', 'garlic' => 'roshun rosun',
        'ginger' => 'ada', 'green_chilli' => 'kacha kancha morich marich', 'tomato' => 'tometo',
        'brinjal' => 'begun eggplant', 'pumpkin' => 'mishti misti kumra', 'cucumber' => 'shosha sosha',
        'cauliflower' => 'fulkopi phulkopi ful kopi', 'cabbage' => 'badhakopi bandhakopi patakopi badha kopi',
        'fish_rui' => 'ruhi mach', 'fish_katla' => 'katol mach', 'fish_pangas' => 'pangash mach',
        'fish_tilapia' => 'telapia mach', 'fish_hilsa' => 'ilish elish mach', 'fish_prawn' => 'golda chingri mach shrimp',
        'beef' => 'gorur goru mangsho mangso', 'mutton' => 'khasir khashir khasi mangsho mangso',
        'chicken_broiler' => 'murgi boiler', 'chicken_sonali' => 'shonali murgi',
        'chicken_deshi' => 'desi murgi', 'duck' => 'hash hans',
        'egg_chicken' => 'murgir dim', 'egg_duck' => 'hasher dim',
        'milk_cow' => 'gorur dudh dud',
        'oil_mustard' => 'shorishar sorisar shorisha sorisha tel', 'oil_soybean' => 'soyabin soyabean tel',
    ];

    public const GROUPS = ['grain', 'vegetable', 'fish', 'meat', 'poultry', 'egg', 'dairy', 'oil'];

    /** Groups whose price changes during the day, possibly several times. All others have one price per day. */
    public const INTRADAY_GROUPS = ['vegetable', 'fish'];

    /** When during the day a vegetable or fish price applied. */
    public const SESSIONS = ['morning', 'afternoon', 'evening'];

    /** The session for a product with one price per day, and for every estimate. The session CHECK enforces both. */
    public const DAY_SESSION = 'all_day';

    /** What a contributor records: an actual price they saw, or their estimate for tomorrow. */
    public const KINDS = ['actual', 'estimate'];

    public const TYPES = ['retail', 'wholesale'];

    /** Largest price per unit accepted (also a CHECK constraint). */
    public const MAX_PRICE = '100000';

    /** How far back a price may be dated: one year. Older prices are not "local prices" a buyer can use. */
    public const MAX_AGE_DAYS = 365;

    public const PER_PAGE = 15;

    /** A contributor may correct or withdraw their own entry for this many days after recording it. */
    public const CORRECTION_DAYS = 7;

    /** "Today" for the price date is the Bangladesh calendar date. Timestamps stay in UTC. */
    public const TIMEZONE = 'Asia/Dhaka';

    /**
     * What the contributor chooses. contributor_id and version are set by MarketPriceService,
     * so a form can never choose who recorded the price or its version.
     */
    protected $fillable = ['market_id', 'item_code', 'price_type', 'unit_price', 'price_date', 'price_session', 'is_estimate', 'note'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2', // exact string ("35.50"), never a float
            'price_date' => 'date',
            'is_estimate' => 'boolean',
            'version' => 'integer',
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

    /** Every correction of this entry, newest first. */
    public function revisions(): HasMany
    {
        return $this->hasMany(MarketPriceRevision::class)->orderByDesc('id');
    }

    /** Is this entry still within the correction window (CORRECTION_DAYS after it was recorded)? */
    public function canStillChange(): bool
    {
        return $this->created_at !== null && $this->created_at->greaterThanOrEqualTo(now()->subDays(self::CORRECTION_DAYS));
    }

    /** Has the price or note been corrected at least once? (Every change raises the version.) */
    public function isCorrected(): bool
    {
        return $this->version > 1;
    }

    /** The entries one contributor recorded, for "My prices". */
    public function scopeRecordedBy(Builder $query, User $contributor): void
    {
        $query->where('contributor_id', $contributor->id);
    }

    /** Today's date in Bangladesh, as YYYY-MM-DD. */
    public static function today(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    /** Tomorrow in Bangladesh, as YYYY-MM-DD: the only date an estimate may be for. */
    public static function tomorrow(): string
    {
        return Carbon::parse(self::today())->addDay()->toDateString();
    }

    /** The oldest price date accepted, as YYYY-MM-DD. */
    public static function earliestDate(): string
    {
        return Carbon::parse(self::today())->subDays(self::MAX_AGE_DAYS)->toDateString();
    }

    /** @return list<string> every item code */
    public static function itemCodes(): array
    {
        return array_keys(self::ITEMS);
    }

    /** Does this product's price change during the day (vegetables and fish)? Unknown codes: no. */
    public static function changesDuringDay(?string $itemCode): bool
    {
        return in_array(self::ITEMS[$itemCode ?? ''][0] ?? null, self::INTRADAY_GROUPS, true);
    }

    /** @return array<string, string> code => item name, in the page language or the given one */
    public static function itemNames(?string $locale = null): array
    {
        return [
            'rice_coarse' => __('Rice (coarse)', [], $locale),
            'rice_medium' => __('Rice (medium)', [], $locale),
            'rice_fine' => __('Rice (fine)', [], $locale),
            'wheat' => __('Wheat', [], $locale),
            'maize' => __('Maize', [], $locale),
            'lentil' => __('Lentil (masur)', [], $locale),
            'potato' => __('Potato', [], $locale),
            'onion' => __('Onion', [], $locale),
            'garlic' => __('Garlic', [], $locale),
            'ginger' => __('Ginger', [], $locale),
            'green_chilli' => __('Green chilli', [], $locale),
            'tomato' => __('Tomato', [], $locale),
            'brinjal' => __('Brinjal', [], $locale),
            'pumpkin' => __('Pumpkin', [], $locale),
            'cucumber' => __('Cucumber', [], $locale),
            'cauliflower' => __('Cauliflower', [], $locale),
            'cabbage' => __('Cabbage', [], $locale),
            'fish_rui' => __('Rui (fish)', [], $locale),
            'fish_katla' => __('Katla (fish)', [], $locale),
            'fish_pangas' => __('Pangas (fish)', [], $locale),
            'fish_tilapia' => __('Tilapia (fish)', [], $locale),
            'fish_hilsa' => __('Hilsa (fish)', [], $locale),
            'fish_prawn' => __('Galda prawn', [], $locale),
            'beef' => __('Beef', [], $locale),
            'mutton' => __('Mutton (goat)', [], $locale),
            'chicken_broiler' => __('Chicken (broiler)', [], $locale),
            'chicken_sonali' => __('Chicken (sonali)', [], $locale),
            'chicken_deshi' => __('Chicken (deshi)', [], $locale),
            'duck' => __('Duck', [], $locale),
            'egg_chicken' => __('Chicken eggs', [], $locale),
            'egg_duck' => __('Duck eggs', [], $locale),
            'milk_cow' => __('Cow milk', [], $locale),
            'oil_mustard' => __('Mustard oil', [], $locale),
            'oil_soybean' => __('Soybean oil', [], $locale),
        ];
    }

    /**
     * code => "Potato (per kg)", for the item select box. The unit is in the name, so a contributor always knows
     * whether to enter the price for a kilogram, a litre or a dozen (this works without JavaScript).
     *
     * @return array<string, string>
     */
    public static function itemOptions(): array
    {
        $names = self::itemNames();

        return collect(self::ITEMS)
            ->mapWithKeys(fn (array $meta, string $code) => [$code => __(':item (per :unit)', ['item' => $names[$code], 'unit' => self::unitName($meta[1])])])
            ->all();
    }

    /**
     * code => the words that find this product when someone types in the select box: its English and Bangla names,
     * and Bangla typed in English letters. The same words work whatever the page language is.
     *
     * @return array<string, string>
     */
    public static function itemSearchWords(): array
    {
        $english = self::itemNames('en');
        $bangla = self::itemNames('bn');

        return collect(self::ITEM_SPELLINGS)
            ->map(fn (string $spellings, string $code) => $english[$code].' '.$bangla[$code].' '.$spellings)
            ->all();
    }

    /** @return array<string, string> group => label */
    public static function groupLabels(): array
    {
        return [
            'grain' => __('Grains and pulses'),
            'vegetable' => __('Vegetables'),
            'fish' => __('Fish'),
            'meat' => __('Meat'),
            'poultry' => __('Poultry'),
            'egg' => __('Eggs'),
            'dairy' => __('Milk'),
            'oil' => __('Oil'),
        ];
    }

    /** "kg", "litre" or "dozen", in the page language. */
    public static function unitName(string $unit): string
    {
        return match ($unit) {
            'kg' => __('kg'),
            'litre' => __('litre'),
            'dozen' => __('dozen'),
            default => $unit,
        };
    }

    /** @return array<string, string> code => label */
    public static function sessionLabels(): array
    {
        return [
            'morning' => __('Morning'),
            'afternoon' => __('Afternoon'),
            'evening' => __('Evening'),
            'all_day' => __('Whole day'),
        ];
    }

    /** @return array<string, string> code => label */
    public static function typeLabels(): array
    {
        return [
            'retail' => __('Retail'),
            'wholesale' => __('Wholesale'),
        ];
    }

    public function itemName(): string
    {
        return self::itemNames()[$this->item_code] ?? $this->item_code;
    }

    /** The unit this row's price is for: kg, litre or dozen. */
    public function unit(): string
    {
        return self::ITEMS[$this->item_code][1] ?? 'kg';
    }

    public function unitLabel(): string
    {
        return self::unitName($this->unit());
    }

    public function typeLabel(): string
    {
        return self::typeLabels()[$this->price_type] ?? $this->price_type;
    }

    public function sessionLabel(): string
    {
        return self::sessionLabels()[$this->price_session] ?? $this->price_session;
    }

    /** How many days before today (Bangladesh calendar) this price applied: 0 = today. */
    public function daysOld(): int
    {
        return (int) $this->price_date->copy()->startOfDay()->diffInDays(Carbon::parse(self::today()), false);
    }

    /** "today", "yesterday" or "12 days ago", with Bangla digits on Bangla pages. */
    public function ageLabel(): string
    {
        $days = $this->daysOld();

        return match (true) {
            $days <= 0 => __('today'),
            $days === 1 => __('yesterday'),
            default => CropListing::localiseDigits(__(':count days ago', ['count' => $days])),
        };
    }

    /** "14 Nov 2026", with Bangla digits on Bangla pages. */
    public function priceDateForDisplay(): string
    {
        return CropListing::localiseDigits($this->price_date->translatedFormat('j M Y'));
    }
}
