<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| F2: a farmer-declared sorting category on each crop listing, so buyers can filter by quality.
| Spec: docs/features/F2-crop-search-and-bulk-requests.md §10.
|
| - sorted:      the farmer sorted this lot for uniform size or condition (handling, NOT a certificate)
| - mixed:       a mixed lot (mixed sizes or condition)
| - unspecified: the farmer did not say. Every listing that existed before F2 gets this value, so nothing
|                is guessed from the quality text. quality_description (the farmer's own words) stays as it is.
|
| Additive and safe on a database that already has listings: the column has a default.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crop_listings', function (Blueprint $table) {
            $table->string('quality_grade', 16)->default('unspecified')->after('quality_description');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE crop_listings
                ADD CONSTRAINT crop_listings_quality_grade_check CHECK (quality_grade IN ('sorted', 'mixed', 'unspecified'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE crop_listings DROP CHECK crop_listings_quality_grade_check');
        }

        Schema::table('crop_listings', function (Blueprint $table) {
            $table->dropColumn('quality_grade');
        });
    }
};
