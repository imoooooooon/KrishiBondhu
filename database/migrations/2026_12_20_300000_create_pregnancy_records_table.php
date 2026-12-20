<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pregnancy_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cattle_id')->constrained('cattle')->restrictOnDelete();
            $table->foreignId('insemination_record_id')->nullable()->constrained('insemination_records')->restrictOnDelete();
            $table->date('checked_on');
            $table->string('status', 24);
            $table->date('expected_calving_on')->nullable();
            $table->date('next_check_on')->nullable();
            $table->date('actual_calving_on')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['cattle_id', 'checked_on']);
            $table->index(['cattle_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pregnancy_records');
    }
};
