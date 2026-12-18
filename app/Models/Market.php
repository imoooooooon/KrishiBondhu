<?php

namespace App\Models;

use App\Services\Districts;
use Database\Factories\MarketFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A local market (shared reference data for F11 prices and F12 map/distance).
 * The initial markets are inserted by the markets migration; administrators will manage them later (/admin/markets).
 * F12: latitude and longitude are both set or both empty (a CHECK constraint); a market without them is still
 * used for prices but has no distance.
 */
class Market extends Model
{
    /** @use HasFactory<MarketFactory> */
    use HasFactory;

    protected $fillable = ['name', 'name_bn', 'upazila', 'district', 'latitude', 'longitude'];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
        ];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(MarketPrice::class);
    }

    /** F12: whether the market's location has been added. */
    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /** F12: the market on openstreetmap.org (an outside website), or null without a location. */
    public function openStreetMapUrl(): ?string
    {
        if (! $this->hasLocation()) {
            return null;
        }

        return 'https://www.openstreetmap.org/?'.http_build_query(['mlat' => $this->latitude, 'mlon' => $this->longitude])
            .'#map=16/'.$this->latitude.'/'.$this->longitude;
    }

    /** The market name in the page language. */
    public function displayName(): string
    {
        return app()->getLocale() === 'bn' ? $this->name_bn : $this->name;
    }

    /** "Kawran Bazar — Tejgaon, Dhaka", for select boxes and tables. */
    public function label(): string
    {
        return $this->displayName().' — '.$this->upazila.', '.$this->district;
    }

    /** @return array<int, string> id => label, ordered by district then name, for select boxes */
    public static function options(): array
    {
        return self::query()->orderBy('district')->orderBy('name')->get()
            ->mapWithKeys(fn (Market $market) => [$market->id => $market->label()])
            ->all();
    }

    /**
     * id => the words that find this market when someone types in the select box: both names, upazila, and the
     * district in English and Bangla.
     * The label shows the name in one language only.
     *
     * @return array<int, string>
     */
    public static function searchWords(): array
    {
        return self::query()->get()
            ->mapWithKeys(fn (Market $market) => [$market->id => "{$market->name} {$market->name_bn} {$market->upazila} {$market->district} ".(Districts::NAMES_BN[$market->district] ?? '')])
            ->all();
    }
}
