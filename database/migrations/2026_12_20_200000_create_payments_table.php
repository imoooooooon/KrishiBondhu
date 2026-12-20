<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| F26: every attempt to pay for an order online (provider test environment). One order can have several attempts, but at
| most one of them can be "paid": paid_order_id holds the order's id only for a paid row, and it is unique.
| No card number, mobile wallet number or personal detail of the payer is stored.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('reference', 30)->unique();              // our transaction id at the provider (tran_id); random
            $table->decimal('amount', 16, 2);                       // BDT: copied from the order's confirmed total
            $table->string('status', 12);                           // started | paid | failed | cancelled | review
            $table->string('failure_code', 40)->nullable();         // why an attempt failed, as a short safe word
            $table->string('validation_id', 80)->nullable();        // provider's val_id, saved when it confirms the payment
            $table->string('bank_transaction_id', 100)->nullable(); // for looking the payment up at the provider
            $table->string('method', 60)->nullable();               // card or wallet type, e.g. VISA or BKASH; never a number
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('paid_order_id')->nullable()->virtualAs("CASE WHEN status = 'paid' THEN order_id END")->unique();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE payments
                ADD CONSTRAINT payments_status_check CHECK (status IN ('started', 'paid', 'failed', 'cancelled', 'review')),
                ADD CONSTRAINT payments_amount_check CHECK (amount > 0),
                ADD CONSTRAINT payments_paid_check CHECK (status <> 'paid' OR (validation_id IS NOT NULL AND paid_at IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
