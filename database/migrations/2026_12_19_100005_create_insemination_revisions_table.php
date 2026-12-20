<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insemination_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('insemination_record_id')->constrained()->restrictOnDelete();
            $table->foreignId('corrected_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->string('reason', 500);
            $table->timestamp('created_at');
            $table->unique(['insemination_record_id', 'version'], 'insemination_revision_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insemination_revisions');
    }
};
