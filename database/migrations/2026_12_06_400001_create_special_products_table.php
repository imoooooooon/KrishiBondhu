<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Special products (an addition to F11): something unusual a market price contributor saw at a market, e.g. a 30 kg
| hilsa at Mawa Ghat. Shown as breaking news on the landing page for 3 days after the day it was seen.
| Spec: docs/features/F11-market-price-tracking.md (special products). Issue #71.
|
| - unit_price is an exact DECIMAL, per unit (kg, piece, litre, dozen), never a float. Up to 10 crore taka: a famous
|   Eid bull sold "per piece" can cost tens of lakhs.
| - item_code is optional: it links the special product to an F11 product (and its group) when there is one.
| - The photo is optional; both paths are set or neither. Files live on the private disk.
| - Withdrawn = soft deleted with a reason (like F11 prices): hidden everywhere, kept in the database.
| - submission_token: sending the same form twice records one special product.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('special_products', function (Blueprint $table) {
            $table->id();
            // restrictOnDelete: a market or contributor with special products cannot be deleted by accident.
            $table->foreignId('market_id')->constrained('markets')->restrictOnDelete();
            $table->foreignId('contributor_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 80); // the headline, e.g. "মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ!"
            $table->string('product_name', 60); // what it is, e.g. "Hilsa" or "Camel meat"
            $table->string('item_code', 30)->nullable();
            $table->decimal('unit_price', 12, 2);
            $table->string('unit', 10);
            $table->date('seen_on');
            $table->string('story', 300)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('photo_thumbnail_path')->nullable();
            $table->unsignedSmallInteger('photo_width')->nullable();
            $table->unsignedSmallInteger('photo_height')->nullable();
            $table->uuid('submission_token')->unique();
            $table->unsignedInteger('version')->default(1);
            $table->string('withdrawal_reason', 200)->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['seen_on', 'deleted_at']); // breaking news: the last 3 days, not withdrawn
            $table->index(['contributor_id', 'created_at']); // "my special products" and the daily limit
        });

        // A CHECK that evaluates to NULL passes in MySQL, so the NOT NULL cases are written out.
        DB::statement('ALTER TABLE special_products ADD CONSTRAINT special_products_price_check CHECK (unit_price > 0 AND unit_price <= 100000000)');
        DB::statement("ALTER TABLE special_products ADD CONSTRAINT special_products_unit_check CHECK (unit IN ('kg', 'piece', 'litre', 'dozen'))");
        DB::statement('ALTER TABLE special_products ADD CONSTRAINT special_products_photo_check CHECK ('
            .'(photo_path IS NULL AND photo_thumbnail_path IS NULL) OR (photo_path IS NOT NULL AND photo_thumbnail_path IS NOT NULL))');
        DB::statement('ALTER TABLE special_products ADD CONSTRAINT special_products_withdrawal_check CHECK ('
            .'deleted_at IS NULL OR withdrawal_reason IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('special_products');
    }
};
