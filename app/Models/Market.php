<?php

namespace App\Models;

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

    /** The 64 districts in Bangla. Markets store the district in English; this is only used to search the market list. */
    public const DISTRICTS_BN = [
        'Bagerhat' => 'বাগেরহাট', 'Bandarban' => 'বান্দরবান', 'Barguna' => 'বরগুনা', 'Barishal' => 'বরিশাল',
        'Bhola' => 'ভোলা', 'Bogura' => 'বগুড়া', 'Brahmanbaria' => 'ব্রাহ্মণবাড়িয়া', 'Chandpur' => 'চাঁদপুর',
        'Chapainawabganj' => 'চাঁপাইনবাবগঞ্জ', 'Chattogram' => 'চট্টগ্রাম', 'Chuadanga' => 'চুয়াডাঙ্গা', "Cox's Bazar" => 'কক্সবাজার',
        'Cumilla' => 'কুমিল্লা', 'Dhaka' => 'ঢাকা', 'Dinajpur' => 'দিনাজপুর', 'Faridpur' => 'ফরিদপুর',
        'Feni' => 'ফেনী', 'Gaibandha' => 'গাইবান্ধা', 'Gazipur' => 'গাজীপুর', 'Gopalganj' => 'গোপালগঞ্জ',
        'Habiganj' => 'হবিগঞ্জ', 'Jamalpur' => 'জামালপুর', 'Jashore' => 'যশোর', 'Jhalokati' => 'ঝালকাঠি',
        'Jhenaidah' => 'ঝিনাইদহ', 'Joypurhat' => 'জয়পুরহাট', 'Khagrachhari' => 'খাগড়াছড়ি', 'Khulna' => 'খুলনা',
        'Kishoreganj' => 'কিশোরগঞ্জ', 'Kurigram' => 'কুড়িগ্রাম', 'Kushtia' => 'কুষ্টিয়া', 'Lakshmipur' => 'লক্ষ্মীপুর',
        'Lalmonirhat' => 'লালমনিরহাট', 'Madaripur' => 'মাদারীপুর', 'Magura' => 'মাগুরা', 'Manikganj' => 'মানিকগঞ্জ',
        'Meherpur' => 'মেহেরপুর', 'Moulvibazar' => 'মৌলভীবাজার', 'Munshiganj' => 'মুন্সিগঞ্জ', 'Mymensingh' => 'ময়মনসিংহ',
        'Naogaon' => 'নওগাঁ', 'Narail' => 'নড়াইল', 'Narayanganj' => 'নারায়ণগঞ্জ', 'Narsingdi' => 'নরসিংদী',
        'Natore' => 'নাটোর', 'Netrokona' => 'নেত্রকোণা', 'Nilphamari' => 'নীলফামারী', 'Noakhali' => 'নোয়াখালী',
        'Pabna' => 'পাবনা', 'Panchagarh' => 'পঞ্চগড়', 'Patuakhali' => 'পটুয়াখালী', 'Pirojpur' => 'পিরোজপুর',
        'Rajbari' => 'রাজবাড়ী', 'Rajshahi' => 'রাজশাহী', 'Rangamati' => 'রাঙ্গামাটি', 'Rangpur' => 'রংপুর',
        'Satkhira' => 'সাতক্ষীরা', 'Shariatpur' => 'শরীয়তপুর', 'Sherpur' => 'শেরপুর', 'Sirajganj' => 'সিরাজগঞ্জ',
        'Sunamganj' => 'সুনামগঞ্জ', 'Sylhet' => 'সিলেট', 'Tangail' => 'টাঙ্গাইল', 'Thakurgaon' => 'ঠাকুরগাঁও',
    ];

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
            ->mapWithKeys(fn (Market $market) => [$market->id => "{$market->name} {$market->name_bn} {$market->upazila} {$market->district} ".(self::DISTRICTS_BN[$market->district] ?? '')])
            ->all();
    }
}
