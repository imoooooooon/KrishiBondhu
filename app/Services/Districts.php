<?php

namespace App\Services;

/**
 * The 64 districts of Bangladesh. The English name is what the database stores. Used by the seller forms (F1, F25),
 * the delivery cost (F4: same district or another one) and the market search.
 */
class Districts
{
    /** English name => Bangla name. */
    public const NAMES_BN = [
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

    /** Older or other English spellings people still type. */
    private const OTHER_SPELLINGS = [
        'Barisal' => 'Barishal', 'Bogra' => 'Bogura', 'Chapai Nawabganj' => 'Chapainawabganj', 'Chittagong' => 'Chattogram',
        'Comilla' => 'Cumilla', 'Jessore' => 'Jashore', 'Jhenidah' => 'Jhenaidah', 'Khagrachari' => 'Khagrachhari',
        'Maulvibazar' => 'Moulvibazar', 'Netrakona' => 'Netrokona',
    ];

    /** @return array<string, string> English name => name in the page language, for select boxes */
    public static function options(): array
    {
        $names = array_keys(self::NAMES_BN);

        return app()->getLocale() === 'bn' ? self::NAMES_BN : array_combine($names, $names);
    }

    /** @return array<string, string> English name => every spelling that finds it when someone types in the select box */
    public static function searchWords(): array
    {
        return collect(self::NAMES_BN)
            ->map(fn (string $bangla, string $english) => implode(' ', [$english, $bangla, ...array_keys(self::OTHER_SPELLINGS, $english)]))
            ->all();
    }

    /** The district in the page language. */
    public static function label(?string $district): string
    {
        return self::options()[$district] ?? (string) $district;
    }

    /**
     * The district in a typed area such as "Shibganj, Bogura", or null. The LAST one named wins, because an area is
     * written upazila first: "Sherpur, Bogura" is in Bogura, although Sherpur is a district too.
     */
    public static function inText(?string $area): ?string
    {
        $found = null;
        $last = -1;
        foreach ([...array_combine(array_keys(self::NAMES_BN), array_keys(self::NAMES_BN)), ...array_flip(self::NAMES_BN), ...self::OTHER_SPELLINGS] as $spelling => $district) {
            $position = mb_strripos((string) $area, $spelling);
            if ($position !== false && $position > $last) {
                [$found, $last] = [$district, $position];
            }
        }

        return $found;
    }
}
