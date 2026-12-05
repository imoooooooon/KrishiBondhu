<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| F3: price negotiations. Spec: docs/features/F3-limited-bulk-price-negotiation.md §12.
|
| price_offers: one negotiation ("thread") between one buyer and the seller of one item. The item is EITHER a crop
| listing (F1) OR a farm-supply product (F25), never both. Item, buyer, seller, quantity, unit and currency are fixed
| when the buyer opens it; only the price per unit moves. The item's name, unit and listed price are copied in, so
| the thread still reads correctly after the item is edited or removed.
|
| price_offer_events: the timeline. Append-only: the buyer's opening offer, counters, and the final accept, decline,
| withdraw or "no longer available". Each proposal stores who made it and the exact price per unit.
|
| Integrity in the database, not only in PHP:
| - one OPEN thread per buyer and item: open_slot is 1 while waiting and NULL once finished; MySQL allows many NULLs
|   in a unique index, so finished threads never block a new one, but two open ones cannot exist (even in a race);
| - the agreement (agreed price, accepted event, time) is set together and only on an "agreed" thread, and the
|   accepted event must belong to the same thread (composite foreign key);
| - nothing is ever hard-deleted, so every foreign key restricts deletion (no cascade can erase an agreement).
| No private seller minimum is ever copied into these tables.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('crop_listing_id')->nullable()->constrained('crop_listings')->restrictOnDelete();
            $table->foreignId('agricultural_product_id')->nullable()->constrained('agricultural_products')->restrictOnDelete();

            // Fixed terms, copied when the thread is opened.
            $table->string('item_name', 120);
            $table->string('unit_code', 10);
            $table->char('currency', 3)->default('BDT');
            $table->decimal('quantity', 12, 3);
            $table->decimal('listed_unit_price', 10, 2);   // the public price when the offer was made
            $table->unsignedInteger('terms_revision');     // the item's terms_revision at opening (spec §13)

            // Where the negotiation stands. current_unit_price = the latest proposal (offer or counter).
            $table->string('status', 16);                  // waiting_seller | waiting_buyer | agreed | declined | withdrawn | unavailable
            $table->unsignedTinyInteger('open_slot')->nullable(); // 1 while waiting, NULL when finished
            $table->decimal('current_unit_price', 10, 2);

            // The agreement: all three set together, only when status = agreed.
            $table->unsignedBigInteger('accepted_event_id')->nullable();
            $table->decimal('agreed_unit_price', 10, 2)->nullable();
            $table->timestamp('agreed_at')->nullable();
            $table->timestamp('closed_at')->nullable();    // when it finished, whatever the outcome

            $table->unsignedInteger('version')->default(1);
            $table->char('submission_token', 36);
            $table->timestamps();

            $table->unique(['buyer_id', 'submission_token']);                      // one thread per "Send offer" form
            $table->unique(['buyer_id', 'crop_listing_id', 'open_slot'], 'price_offers_open_crop_unique');
            $table->unique(['buyer_id', 'agricultural_product_id', 'open_slot'], 'price_offers_open_product_unique');
            // "My negotiations": the buyer's side and the seller's side, most recently updated first.
            $table->index(['buyer_id', 'updated_at', 'id'], 'price_offers_buyer_inbox_index');
            $table->index(['seller_id', 'updated_at', 'id'], 'price_offers_seller_inbox_index');
        });

        Schema::create('price_offer_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_offer_id')->constrained('price_offers')->restrictOnDelete();
            $table->unsignedInteger('sequence');           // 1, 2, 3 … within the thread (equals the thread version after it)
            $table->string('kind', 16);                    // offer | counter | accept | decline | withdraw | unavailable
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete(); // NULL = the system
            $table->decimal('unit_price', 10, 2)->nullable();  // offer and counter: the proposed price; accept: the accepted price
            $table->char('response_token', 36)->nullable(); // the form token of a person's reply, for safe retries
            $table->timestamp('created_at');

            $table->unique(['price_offer_id', 'sequence']);
            $table->unique(['price_offer_id', 'response_token']);
            $table->unique(['price_offer_id', 'id']);      // target of the thread's composite foreign key
        });

        Schema::table('price_offers', function (Blueprint $table) {
            // The accepted event must be one of THIS thread's events.
            $table->foreign(['id', 'accepted_event_id'], 'price_offers_accepted_event_fk')
                ->references(['price_offer_id', 'id'])->on('price_offer_events')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE price_offers
                ADD CONSTRAINT price_offers_one_item_check
                    CHECK ((crop_listing_id IS NULL) <> (agricultural_product_id IS NULL)),
                ADD CONSTRAINT price_offers_parties_check CHECK (buyer_id <> seller_id),
                ADD CONSTRAINT price_offers_status_check
                    CHECK (status IN ('waiting_seller', 'waiting_buyer', 'agreed', 'declined', 'withdrawn', 'unavailable')),
                ADD CONSTRAINT price_offers_open_slot_check CHECK (
                    (status IN ('waiting_seller', 'waiting_buyer') AND open_slot IS NOT NULL AND open_slot = 1)
                    OR (status NOT IN ('waiting_seller', 'waiting_buyer') AND open_slot IS NULL)),
                ADD CONSTRAINT price_offers_agreement_check CHECK (
                    (status = 'agreed' AND accepted_event_id IS NOT NULL AND agreed_unit_price IS NOT NULL AND agreed_at IS NOT NULL)
                    OR (status <> 'agreed' AND accepted_event_id IS NULL AND agreed_unit_price IS NULL AND agreed_at IS NULL)),
                ADD CONSTRAINT price_offers_closed_check CHECK (
                    (status IN ('waiting_seller', 'waiting_buyer')) = (closed_at IS NULL)),
                ADD CONSTRAINT price_offers_quantity_check CHECK (quantity > 0 AND quantity <= 1000000),
                ADD CONSTRAINT price_offers_prices_check CHECK (listed_unit_price > 0 AND current_unit_price > 0
                    AND current_unit_price <= listed_unit_price AND listed_unit_price <= 1000000),
                ADD CONSTRAINT price_offers_currency_check CHECK (currency = 'BDT'),
                ADD CONSTRAINT price_offers_version_check CHECK (version >= 1 AND terms_revision >= 1)");
            DB::statement("ALTER TABLE price_offer_events
                ADD CONSTRAINT price_offer_events_kind_check
                    CHECK (kind IN ('offer', 'counter', 'accept', 'decline', 'withdraw', 'unavailable')),
                ADD CONSTRAINT price_offer_events_price_check CHECK (
                    (kind IN ('offer', 'counter', 'accept') AND unit_price IS NOT NULL AND unit_price > 0)
                    OR (kind NOT IN ('offer', 'counter', 'accept') AND unit_price IS NULL)),
                ADD CONSTRAINT price_offer_events_actor_check CHECK (kind = 'unavailable' OR actor_id IS NOT NULL),
                ADD CONSTRAINT price_offer_events_sequence_check CHECK (sequence >= 1)");
        }
    }

    public function down(): void
    {
        Schema::table('price_offers', function (Blueprint $table) {
            $table->dropForeign('price_offers_accepted_event_fk');
        });
        Schema::dropIfExists('price_offer_events');
        Schema::dropIfExists('price_offers');
    }
};
