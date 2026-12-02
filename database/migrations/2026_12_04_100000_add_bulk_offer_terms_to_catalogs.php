<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| F3 (limited bulk price negotiation): bulk offer settings on crop listings, and a terms revision on both catalogs.
| Spec: docs/features/F3-limited-bulk-price-negotiation.md §9, §12, §13.
|
| crop_listings (F1):
| - bulk_min_quantity:   PUBLIC. From this quantity (in the listing's own unit) a buyer may offer their own price.
| - bulk_min_unit_price: PRIVATE. The farmer's lowest acceptable price per unit. Never shown to buyers.
|   Both empty = fixed price only. Every listing that existed before F3 stays fixed price: nothing is guessed.
|   Same columns and rules as F25's agricultural_products, which already has them.
|
| crop_listings and agricultural_products:
| - terms_revision: goes up by one whenever a term a negotiation depends on changes (price, unit, the two bulk
|   settings, published/hidden). A negotiation remembers the revision it was opened with; if it differs later,
|   its old terms can no longer be accepted (F3 spec §13). Text and photo edits do not change it.
|   The models raise it (App\Models\Concerns\HasBulkOfferTerms), so every writer does it the same way.
|
| Additive and safe on a database that already has rows: the new columns are nullable or have a default.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crop_listings', function (Blueprint $table) {
            $table->decimal('bulk_min_quantity', 12, 3)->nullable()->after('price_per_unit');   // public threshold
            $table->decimal('bulk_min_unit_price', 10, 2)->nullable()->after('bulk_min_quantity'); // private minimum
            $table->unsignedInteger('terms_revision')->default(1)->after('version');
        });

        Schema::table('agricultural_products', function (Blueprint $table) {
            $table->unsignedInteger('terms_revision')->default(1)->after('version');
        });

        // A CHECK that evaluates to NULL counts as passed in MySQL, so the pair rule says IS NOT NULL explicitly.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE crop_listings
                ADD CONSTRAINT crop_listings_bulk_check CHECK (
                    (bulk_min_quantity IS NULL AND bulk_min_unit_price IS NULL)
                    OR (bulk_min_quantity IS NOT NULL AND bulk_min_unit_price IS NOT NULL
                        AND bulk_min_quantity > 0 AND bulk_min_quantity <= 1000000
                        AND bulk_min_unit_price > 0 AND bulk_min_unit_price <= price_per_unit)),
                ADD CONSTRAINT crop_listings_whole_bulk_check
                    CHECK (bulk_min_quantity IS NULL OR unit_code <> 'piece' OR bulk_min_quantity = FLOOR(bulk_min_quantity)),
                ADD CONSTRAINT crop_listings_terms_revision_check CHECK (terms_revision >= 1)");
            DB::statement('ALTER TABLE agricultural_products
                ADD CONSTRAINT agricultural_products_terms_revision_check CHECK (terms_revision >= 1)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE crop_listings DROP CHECK crop_listings_bulk_check, DROP CHECK crop_listings_whole_bulk_check,
                DROP CHECK crop_listings_terms_revision_check');
            DB::statement('ALTER TABLE agricultural_products DROP CHECK agricultural_products_terms_revision_check');
        }

        Schema::table('agricultural_products', function (Blueprint $table) {
            $table->dropColumn('terms_revision');
        });

        Schema::table('crop_listings', function (Blueprint $table) {
            $table->dropColumn(['bulk_min_quantity', 'bulk_min_unit_price', 'terms_revision']);
        });
    }
};
