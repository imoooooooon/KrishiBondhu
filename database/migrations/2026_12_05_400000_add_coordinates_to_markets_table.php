<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| F12 (market location and distance): where each market is. Spec: docs/features/F12-market-location-distance.md.
|
| - Added in its own migration, as F11's spec asks; the F11 columns are not renamed.
| - DECIMAL(8,6) / DECIMAL(9,6): six decimal places is about 0.1 m, far more than a market needs, and exact.
| - Nullable, but both or neither: an administrator may add a market before its location is known; it is still
|   available for F11 prices and is listed on the F12 pages as "location not added yet".
| - Coordinates of the 8 initial markets were checked on OpenStreetMap (Nominatim) on 2026-12-05.
*/
return new class extends Migration
{
    /** name + district => [latitude, longitude] */
    private const LOCATIONS = [
        ['Kawran Bazar', 'Dhaka', 23.751270, 90.392780],
        ['Shyambazar', 'Dhaka', 23.703960, 90.413580],
        ['Jatrabari', 'Dhaka', 23.709400, 90.433810],
        ['Khatunganj', 'Chattogram', 22.339190, 91.843130],
        ['Reazuddin Bazar', 'Chattogram', 22.335950, 91.830030],
        ['Mohasthan Hat', 'Bogura', 24.950570, 89.345240],
        ['Baneshwar Hat', 'Rajshahi', 24.367580, 88.758410],
        ['Shaheb Bazar', 'Rajshahi', 24.364840, 88.600100],
    ];

    public function up(): void
    {
        Schema::table('markets', function (Blueprint $table) {
            $table->decimal('latitude', 8, 6)->nullable()->after('district');
            $table->decimal('longitude', 9, 6)->nullable()->after('latitude');
        });

        // A CHECK that evaluates to NULL passes in MySQL, so "both or neither" is spelled out.
        DB::statement('ALTER TABLE markets ADD CONSTRAINT markets_coordinates_check CHECK ('
            .'(latitude IS NULL AND longitude IS NULL) OR '
            .'(latitude IS NOT NULL AND longitude IS NOT NULL '
            .'AND latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180))');

        foreach (self::LOCATIONS as [$name, $district, $latitude, $longitude]) {
            DB::table('markets')->where('name', $name)->where('district', $district)
                ->update(['latitude' => $latitude, 'longitude' => $longitude]);
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE markets DROP CHECK markets_coordinates_check');

        Schema::table('markets', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude']);
        });
    }
};
