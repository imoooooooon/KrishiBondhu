<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Job complaint handling (F22). Builds on farm_jobs (F20) and bookings (F21). Rules: docs/features/F22-job-complaints.md.
|
| complaints         One report by a farmer or worker about a job, or about one booking of that job. Only the person
|                    who wrote it and administrators can read it. status: submitted | under_review | resolved.
|                    "version" goes up by one on every administrator update, so a form opened before someone else's
|                    update is refused instead of overwriting it. "submission_token" makes a double click harmless.
| complaint_updates  Append-only history: the submission, every administrator response and every status change,
|                    with who did it and when. Rows are never edited or deleted, so the history stays complete.
|
| Deletion: jobs, applications and bookings are never deleted (F20/F21 close them instead), and there is no account
| deletion. The foreign keys still RESTRICT, so nothing can silently erase the job, booking or person a complaint is about.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complainant_id')->constrained('users')->restrictOnDelete();
            $table->string('complainant_role', 10);       // farmer | worker: how the complainant took part in the job
            $table->foreignId('farm_job_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->restrictOnDelete(); // always a booking OF farm_job_id
            $table->string('subject', 150);
            $table->text('description');
            $table->string('status', 20);
            $table->unsignedInteger('version')->default(1);
            $table->uuid('submission_token');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['complainant_id', 'submission_token']); // the same form sent twice makes one complaint
            $table->index(['complainant_id', 'created_at']);         // "My complaints"
            $table->index(['status', 'created_at']);                 // the administrators' list and its status filter
        });

        Schema::create('complaint_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('from_status', 20)->nullable(); // null for the submission itself
            $table->string('to_status', 20);
            $table->text('response')->nullable();           // the administrator's answer; the complainant can read it
            $table->timestamp('created_at');                // append-only: no updated_at

            $table->index(['complaint_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_updates');
        Schema::dropIfExists('complaints');
    }
};
