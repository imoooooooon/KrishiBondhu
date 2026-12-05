<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Adds Mawa Ghat (মাওয়া ঘাট), the fish market at the old ferry ghat on the Padma in Louhajang, Munshiganj, known for
| hilsa. Shared reference data for F11 (prices), F12 (distance) and the special products (issue #71).
| Coordinates checked on OpenStreetMap (Nominatim, "Puraton Feri Ghat", Mawa) on 2026-12-06.
| Administrators will manage markets later (/admin/markets); until then markets are added by migrations like this one.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('markets')->where('name', 'Mawa Ghat')->where('district', 'Munshiganj')->exists()) {
            return;
        }

        DB::table('markets')->insert([
            'name' => 'Mawa Ghat',
            'name_bn' => 'মাওয়া ঘাট',
            'upazila' => 'Louhajang',
            'district' => 'Munshiganj',
            'latitude' => 23.477900,
            'longitude' => 90.253710,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Fails on purpose (foreign key) once prices or special products were recorded at Mawa Ghat: they keep it. */
    public function down(): void
    {
        DB::table('markets')->where('name', 'Mawa Ghat')->where('district', 'Munshiganj')->delete();
    }
};
