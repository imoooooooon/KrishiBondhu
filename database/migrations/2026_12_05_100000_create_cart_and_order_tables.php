<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| F5: cart, orders and stock. Spec: docs/features/F5-cart-order-and-stock-management.md §12.
|
| - A crop listing's `quantity` (F1) and a product's `stock_quantity` (F25) stay the ONE source of available stock.
|   Confirming an order subtracts from it; cancelling a placed order adds the same amount back. Nothing else moves it
|   (the cart holds no stock, processing and completion change nothing).
| - So a listing can now legally reach 0 ("sold out"): the F1 CHECK changes from quantity > 0 to quantity >= 0.
|   New listings still need a positive quantity (form rule). F25 already allowed 0.
| - carts / cart_items: one persistent cart per account; a line is EITHER a crop listing OR a product, once per cart.
|   Cart lines are not history, so they disappear with their cart or item.
| - orders: one buyer, one seller and one catalog (crops or farm supplies) per order. The source is a cart group,
|   an F2 award (bulk_request_awards, keyed by bulk_request_id) or an F3 agreement (price_offers). Each award and
|   each agreement can become at most ONE order (unique keys), even after that order is cancelled.
| - order_items: copied name, unit, quantity and price, so later edits never rewrite an order.
| - order_status_events: the dated timeline both parties see (placed, processing, completed, cancelled).
| - Money: DECIMAL. A line can reach 1,000,000 × ৳1,000,000 = ৳1,000,000,000,000; a cart order has at most 20 lines,
|   so DECIMAL(16,2) (up to ৳99,999,999,999,999.99) holds every subtotal and total.
| - Commercial history is never hard-deleted: every order foreign key restricts deletion.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE crop_listings DROP CHECK crop_listings_quantity_check');
            DB::statement('ALTER TABLE crop_listings ADD CONSTRAINT crop_listings_quantity_check CHECK (quantity >= 0 AND quantity <= 1000000)');
        }

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->unique()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('crop_listing_id')->nullable()->constrained('crop_listings')->cascadeOnDelete();
            $table->foreignId('agricultural_product_id')->nullable()->constrained('agricultural_products')->cascadeOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->char('add_token', 36)->nullable(); // the latest "Add to cart" form, so a double tap adds once
            $table->timestamps();

            $table->unique(['cart_id', 'crop_listing_id']);
            $table->unique(['cart_id', 'agricultural_product_id']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->string('catalog', 8);                 // crop | supply
            $table->string('source', 12);                 // cart | bulk_award | price_offer
            $table->unsignedBigInteger('bulk_request_award_id')->nullable()->unique(); // F2: one order per award
            $table->foreignId('price_offer_id')->nullable()->unique()->constrained('price_offers')->restrictOnDelete(); // F3
            $table->string('status', 12);                 // placed | processing | completed | cancelled
            $table->char('currency', 3)->default('BDT');
            $table->decimal('goods_subtotal', 16, 2);     // goods only: no delivery, fees or payment (F4, F26)
            // F2 awards keep their agreed delivery terms.
            $table->string('delivery_method', 24)->nullable();
            $table->string('delivery_area', 120)->nullable();
            $table->date('available_on')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->char('confirmation_token', 36);       // the review the buyer confirmed
            $table->char('fingerprint', 64);              // sha256 of the reviewed terms
            $table->timestamp('placed_at');
            $table->timestamp('processing_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->foreign('bulk_request_award_id')->references('bulk_request_id')->on('bulk_request_awards')->restrictOnDelete();
            $table->unique(['buyer_id', 'confirmation_token']);
            $table->index(['buyer_id', 'updated_at', 'id'], 'orders_buyer_list_index');
            $table->index(['seller_id', 'catalog', 'updated_at', 'id'], 'orders_seller_list_index');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('crop_listing_id')->nullable()->constrained('crop_listings')->restrictOnDelete();
            $table->foreignId('agricultural_product_id')->nullable()->constrained('agricultural_products')->restrictOnDelete();
            $table->string('item_name', 120);
            $table->string('unit_code', 10);
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_price', 10, 2);
            $table->decimal('line_subtotal', 16, 2);

            $table->unique(['order_id', 'crop_listing_id']);
            $table->unique(['order_id', 'agricultural_product_id']);
        });

        Schema::create('order_status_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->unsignedInteger('sequence');          // 1, 2, 3 … (equals the order version after it)
            $table->string('status', 12);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->unique(['order_id', 'sequence']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE cart_items
                ADD CONSTRAINT cart_items_one_item_check CHECK ((crop_listing_id IS NULL) <> (agricultural_product_id IS NULL)),
                ADD CONSTRAINT cart_items_quantity_check CHECK (quantity > 0 AND quantity <= 1000000)');
            DB::statement("ALTER TABLE orders
                ADD CONSTRAINT orders_parties_check CHECK (buyer_id <> seller_id),
                ADD CONSTRAINT orders_catalog_check CHECK (catalog IN ('crop', 'supply')),
                ADD CONSTRAINT orders_status_check CHECK (status IN ('placed', 'processing', 'completed', 'cancelled')),
                ADD CONSTRAINT orders_source_check CHECK (
                    (source = 'cart' AND bulk_request_award_id IS NULL AND price_offer_id IS NULL)
                    OR (source = 'bulk_award' AND bulk_request_award_id IS NOT NULL AND price_offer_id IS NULL AND catalog = 'crop')
                    OR (source = 'price_offer' AND price_offer_id IS NOT NULL AND bulk_request_award_id IS NULL)),
                ADD CONSTRAINT orders_subtotal_check CHECK (goods_subtotal > 0),
                ADD CONSTRAINT orders_currency_check CHECK (currency = 'BDT'),
                ADD CONSTRAINT orders_times_check CHECK (
                    (status <> 'cancelled' OR cancelled_at IS NOT NULL)
                    AND (status NOT IN ('processing', 'completed') OR processing_at IS NOT NULL)
                    AND (status <> 'completed' OR completed_at IS NOT NULL)),
                ADD CONSTRAINT orders_version_check CHECK (version >= 1)");
            DB::statement('ALTER TABLE order_items
                ADD CONSTRAINT order_items_one_item_check CHECK ((crop_listing_id IS NULL) <> (agricultural_product_id IS NULL)),
                ADD CONSTRAINT order_items_amounts_check CHECK (quantity > 0 AND unit_price > 0 AND line_subtotal > 0)');
            DB::statement("ALTER TABLE order_status_events
                ADD CONSTRAINT order_status_events_status_check CHECK (status IN ('placed', 'processing', 'completed', 'cancelled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_events');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE crop_listings DROP CHECK crop_listings_quantity_check');
            DB::statement('ALTER TABLE crop_listings ADD CONSTRAINT crop_listings_quantity_check CHECK (quantity > 0 AND quantity <= 1000000)');
        }
    }
};
