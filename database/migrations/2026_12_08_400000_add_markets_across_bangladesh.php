<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Adds 40 markets, 5 in each of the 8 divisions, so F11 prices, F12 distances and the F13 comparison cover the whole
| country (issue #78). Shared reference data, like the initial markets and Mawa Ghat.
| Coordinates checked on OpenStreetMap (Nominatim) on 2026-12-08: the market itself where OpenStreetMap has it,
| otherwise the town or area point (as for the initial markets). Upazila and district as OpenStreetMap gives them,
| except Barinagar Bazar, which OpenStreetMap places in Jashore district but Kaliganj (Jhenaidah) upazila: it is
| recorded as Jashore Sadar, Jashore. Kuakata Fish Market stands for the Alipur and Mohipur fish landings nearby.
| A market that already exists (same name and district) is skipped, so running this again changes nothing.
| Administrators will manage markets later (/admin/markets); until then markets are added by migrations like this one.
*/
return new class extends Migration
{
    /** [name, Bangla name, upazila, district, latitude, longitude] */
    private const MARKETS = [
        // Dhaka division
        ['Nitaiganj', 'নিতাইগঞ্জ', 'Narayanganj Sadar', 'Narayanganj', 23.605700, 90.504323],
        ['Bhairab Bazar', 'ভৈরব বাজার', 'Bhairab', 'Kishoreganj', 24.050259, 90.978195],
        ['Babystand Bazar', 'বেবিস্ট্যান্ড বাজার', 'Tangail Sadar', 'Tangail', 24.242792, 89.909270],
        ['Savar Bazar', 'সাভার বাজার', 'Savar', 'Dhaka', 23.848015, 90.242864],
        ['Ghior Hat', 'ঘিওর হাট', 'Ghior', 'Manikganj', 23.899589, 89.871971],
        // Chattogram division
        ['Nimsar Bazar', 'নিমসার বাজার', 'Burichang', 'Cumilla', 23.480877, 91.057337],
        ['Boro Station', 'বড় স্টেশন', 'Chandpur Sadar', 'Chandpur', 23.231166, 90.644096],
        ['Fishery Ghat', 'ফিশারি ঘাট', 'Bakalia', 'Chattogram', 22.328909, 91.847207],
        ['Ashuganj Hat', 'আশুগঞ্জ হাট', 'Ashuganj', 'Brahmanbaria', 24.039108, 91.002716],
        ['Chowmuhani Bazar', 'চৌমুহনী বাজার', 'Begumganj', 'Noakhali', 22.944647, 91.122537],
        // Rajshahi division
        ['Naogaon Kacha Bazar', 'নওগাঁ কাঁচা বাজার', 'Naogaon Sadar', 'Naogaon', 24.806982, 88.942857],
        ['Ullapara Bazar', 'উল্লাপাড়া বাজার', 'Ullapara', 'Sirajganj', 24.313312, 89.569684],
        ['Pabna College Bazar', 'পাবনা কলেজ বাজার', 'Pabna Sadar', 'Pabna', 24.012831, 89.238106],
        ['Chanchkoir Hat', 'চাঁচকৈড় হাট', 'Gurudaspur', 'Natore', 24.372780, 89.245514],
        ['Kansat Bazar', 'কানসাট বাজার', 'Shibganj', 'Chapainawabganj', 24.717393, 88.164911],
        // Khulna division
        ['Khulna Boro Bazar', 'খুলনা বড় বাজার', 'Khulna Sadar', 'Khulna', 22.817166, 89.563759],
        ['Barinagar Bazar', 'বারীনগর বাজার', 'Jashore Sadar', 'Jashore', 23.252127, 89.165848],
        ['Kushtia Boro Bazar', 'কুষ্টিয়া বড় বাজার', 'Kushtia Sadar', 'Kushtia', 23.903933, 89.141290],
        ['Sultanpur Boro Bazar', 'সুলতানপুর বড় বাজার', 'Satkhira Sadar', 'Satkhira', 22.707417, 89.071311],
        ['Chuadanga Boro Bazar', 'চুয়াডাঙ্গা বড় বাজার', 'Chuadanga Sadar', 'Chuadanga', 23.646604, 88.845358],
        // Barishal division
        ['Port Road', 'পোর্ট রোড', 'Barishal Sadar', 'Barishal', 22.706891, 90.377481],
        ['Patharghata', 'পাথরঘাটা', 'Patharghata', 'Barguna', 22.037285, 89.968706],
        ['Kuakata Fish Market', 'কুয়াকাটা মাছ বাজার', 'Kalapara', 'Patuakhali', 21.819046, 90.120352],
        ['Bhimruli Floating Market', 'ভীমরুলী ভাসমান হাট', 'Jhalokati Sadar', 'Jhalokati', 22.713753, 90.162841],
        ['Bhola Bazar', 'ভোলা বাজার', 'Bhola Sadar', 'Bhola', 22.689095, 90.640581],
        // Sylhet division
        ['Kazir Bazar', 'কাজীর বাজার', 'Sylhet Sadar', 'Sylhet', 24.887261, 91.859622],
        ['Goala Bazar', 'গোয়ালাবাজার', 'Balaganj', 'Sylhet', 24.704314, 91.731626],
        ['Sreemangal Bazar', 'শ্রীমঙ্গল বাজার', 'Sreemangal', 'Moulvibazar', 24.309122, 91.730782],
        ['Sunamganj Bazar', 'সুনামগঞ্জ বাজার', 'Sunamganj Sadar', 'Sunamganj', 25.067103, 91.398582],
        ['Shaistaganj Bazar', 'শায়েস্তাগঞ্জ বাজার', 'Habiganj Sadar', 'Habiganj', 24.319786, 91.440631],
        // Rangpur division
        ['City Bazar', 'সিটি বাজার', 'Rangpur Sadar', 'Rangpur', 25.752967, 89.253086],
        ['Bahadur Bazar', 'বাহাদুর বাজার', 'Dinajpur Sadar', 'Dinajpur', 25.626200, 88.632615],
        ['Saidpur Bazar', 'সৈয়দপুর বাজার', 'Saidpur', 'Nilphamari', 25.779846, 88.895238],
        ['Thakurgaon Bazar', 'ঠাকুরগাঁও বাজার', 'Thakurgaon Sadar', 'Thakurgaon', 26.031616, 88.462667],
        ['Dariapur Bazar', 'দারিয়াপুর বাজার', 'Gaibandha Sadar', 'Gaibandha', 25.389970, 89.568830],
        // Mymensingh division
        ['Mechua Bazar', 'মেছুয়া বাজার', 'Mymensingh Sadar', 'Mymensingh', 24.748213, 90.409916],
        ['Jamalpur Sabji Bazar', 'জামালপুর সবজি বাজার', 'Jamalpur Sadar', 'Jamalpur', 24.925912, 89.967546],
        ['Teri Bazar', 'তেরি বাজার', 'Netrokona Sadar', 'Netrokona', 24.884982, 90.732693],
        ['Tarakandi Bazar', 'তারাকান্দি বাজার', 'Sherpur Sadar', 'Sherpur', 25.019301, 90.013837],
        ['Trishal Bazar', 'ত্রিশাল বাজার', 'Trishal', 'Mymensingh', 24.582320, 90.395177],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::MARKETS as [$name, $nameBn, $upazila, $district, $latitude, $longitude]) {
            if (DB::table('markets')->where('name', $name)->where('district', $district)->exists()) {
                continue;
            }

            DB::table('markets')->insert([
                'name' => $name,
                'name_bn' => $nameBn,
                'upazila' => $upazila,
                'district' => $district,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /** Removes only the markets nobody has used: a market with prices or special products is kept (they keep it). */
    public function down(): void
    {
        foreach (self::MARKETS as [$name, , , $district]) {
            $id = DB::table('markets')->where('name', $name)->where('district', $district)->value('id');
            if ($id === null
                || DB::table('market_prices')->where('market_id', $id)->exists()
                || DB::table('special_products')->where('market_id', $id)->exists()) {
                continue;
            }

            DB::table('markets')->where('id', $id)->delete();
        }
    }
};
