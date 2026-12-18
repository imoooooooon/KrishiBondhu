<?php

use App\Services\Districts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| F4: the seller's district, for the delivery rate (same district or another one). The forms require it from now on.
| Older rows get the district named in their typed area. It stays empty where the area names none; the owner chooses
| it at the next edit. Only adds a column, so the previous version of the app keeps working.
*/
return new class extends Migration
{
    private const TABLES = ['crop_listings' => 'harvest_date', 'agricultural_products' => 'description'];

    public function up(): void
    {
        foreach (self::TABLES as $name => $after) {
            Schema::table($name, fn (Blueprint $table) => $table->string('district', 30)->nullable()->after($after));

            foreach (DB::table($name)->whereNotNull('public_area')->distinct()->pluck('public_area') as $area) {
                if ($district = Districts::inText($area)) {
                    DB::table($name)->where('public_area', $area)->update(['district' => $district]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('district'));
        }
    }
};
