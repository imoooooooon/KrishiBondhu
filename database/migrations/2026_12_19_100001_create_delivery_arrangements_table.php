<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| F4: the delivery the buyer chose for an order and the costs they confirmed. One row per order at most; orders placed
| before F4 have none ("goods only"). The amounts are copied here, so changing config/delivery.php never changes an order.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_arrangements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->restrictOnDelete();
            $table->string('method', 24);                     // pickup | buyer_arranged | farmer_arranged | seller_arranged | third_party
            $table->string('seller_district', 30)->nullable();
            $table->string('buyer_district', 30)->nullable(); // not needed for pickup
            $table->decimal('weight_kg', 14, 3);              // estimated (config delivery.unit_kg)
            $table->decimal('delivery_charge', 16, 2);
            $table->decimal('packaging_charge', 16, 2);
            $table->decimal('platform_charge', 16, 2);
            $table->decimal('total', 16, 2);                  // goods + the three charges: what the buyer confirmed
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE delivery_arrangements
                ADD CONSTRAINT delivery_arrangements_method_check CHECK (method IN ('pickup', 'buyer_arranged', 'farmer_arranged', 'seller_arranged', 'third_party')),
                ADD CONSTRAINT delivery_arrangements_amounts_check CHECK (weight_kg > 0 AND delivery_charge >= 0 AND packaging_charge >= 0 AND platform_charge >= 0
                    AND total > delivery_charge + packaging_charge + platform_charge),
                ADD CONSTRAINT delivery_arrangements_free_check CHECK (method NOT IN ('pickup', 'buyer_arranged') OR delivery_charge = 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_arrangements');
    }
};
