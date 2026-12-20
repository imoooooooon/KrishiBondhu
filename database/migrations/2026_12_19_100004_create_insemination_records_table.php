<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insemination_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cattle_id')->constrained('cattle')->restrictOnDelete();
            $table->foreignId('agent_id')->constrained('users')->restrictOnDelete();
            $table->string('agent_name', 255);
            $table->date('service_date');
            $table->string('sire_reference', 120);
            $table->decimal('cost', 12, 2);
            $table->text('notes')->nullable();
            $table->uuid('submission_token');
            $table->json('breeding_check');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['cattle_id', 'agent_id', 'submission_token'], 'insemination_submission_unique');
            $table->index(['cattle_id', 'service_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insemination_records');
    }
};
