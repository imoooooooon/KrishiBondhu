<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->string('source_event', 32)->nullable();
            $table->index(['source_type', 'source_id', 'source_event'], 'reminders_source_event_index');
        });
    }

    public function down(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->dropIndex('reminders_source_event_index');
        });

        Schema::table('reminders', function (Blueprint $table) {
            $table->dropColumn('source_event');
        });
    }
};
