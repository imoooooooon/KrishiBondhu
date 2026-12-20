<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| F4 (issue #108): where the farmer, the seller or a courier brings the goods. Typed by the buyer when confirming.
| Empty for pickup and buyer-arranged transport, and on orders placed before this column existed.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_arrangements', fn (Blueprint $table) => $table->string('delivery_address', 200)->nullable()->after('buyer_district'));
    }

    public function down(): void
    {
        Schema::table('delivery_arrangements', fn (Blueprint $table) => $table->dropColumn('delivery_address'));
    }
};
