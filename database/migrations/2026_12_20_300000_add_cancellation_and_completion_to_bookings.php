<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| F21 (issue #119): what happens to a booking after it is confirmed. Only adds empty columns; existing bookings stay
| confirmed. A cancelled booking has status "cancelled". A completed one keeps status "confirmed" (its places stay
| taken and the workers stay booked that day) and has completed_at.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('cancelled_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();

            $table->foreignId('completion_reported_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('completion_reported_at')->nullable();
            $table->decimal('units_completed', 7, 2)->nullable();   // unit wages only: all booked workers together
            $table->foreignId('completed_by_id')->nullable()->constrained('users')->restrictOnDelete(); // the other side
            $table->timestamp('completed_at')->nullable();
            $table->decimal('final_wage', 15, 2)->nullable();       // calculated when the other side confirms
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by_id');
            $table->dropConstrainedForeignId('completion_reported_by_id');
            $table->dropConstrainedForeignId('completed_by_id');
            $table->dropColumn(['cancelled_at', 'cancel_reason', 'completion_reported_at', 'units_completed', 'completed_at', 'final_wage']);
        });
    }
};
