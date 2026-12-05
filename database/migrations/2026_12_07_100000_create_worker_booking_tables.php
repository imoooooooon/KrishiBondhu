<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Worker booking and wage negotiation (F21). Builds on farm_jobs (F20). Rules: docs/features/F21-worker-booking.md.
|
| worker_groups / worker_group_members  A group leader invites registered workers; only members who accepted
|                                        ("active") can be put on an application's roster.
| job_applications                       One application per applicant (a worker, or a leader for a group) per job.
| job_application_workers                The roster, copied when the application is made and never changed after,
|                                        so later group edits cannot change a booking's headcount.
| wage_offers                            Every offer and counteroffer, kept as history. Only one can be pending.
| bookings                               Created when the farmer confirms. Copies the agreed terms (snapshot).
|
| "active_slot" / "pending_slot" columns are 1 while a row is live and NULL afterwards. MySQL allows many NULLs in a
| unique index, so a unique key on (..., slot) means "at most one LIVE row" while ended rows stay as history.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worker_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leader_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 100);
            $table->timestamps();

            $table->unique(['leader_id', 'name']); // one leader cannot have two groups with the same name
        });

        Schema::create('worker_group_members', function (Blueprint $table) {
            $table->id();
            // Deleting a group deletes its memberships; rosters already sent keep their own copy.
            $table->foreignId('worker_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 10);                 // invited | active
            $table->timestamp('joined_at')->nullable();   // when the worker accepted the invitation
            $table->timestamps();

            $table->unique(['worker_group_id', 'worker_id']);
            $table->index(['worker_id', 'status']);       // "my groups" and "my invitations"
        });

        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            // Jobs and users are never deleted while they have history (restrict).
            $table->foreignId('farm_job_id')->constrained()->restrictOnDelete();
            $table->foreignId('applicant_id')->constrained('users')->restrictOnDelete();  // the worker, or the group leader
            // A deleted group leaves the application intact; group_name keeps the name that was shown to the farmer.
            $table->foreignId('worker_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('group_name', 100)->nullable();
            $table->unsignedSmallInteger('headcount');    // number of rows in job_application_workers
            $table->text('note')->nullable();
            $table->string('status', 12);                 // negotiating | agreed | confirmed | rejected | withdrawn
            $table->unsignedTinyInteger('active_slot')->nullable()->default(1); // 1 until rejected or withdrawn
            $table->foreignId('ended_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['farm_job_id', 'applicant_id', 'active_slot']); // one live application per applicant and job
            $table->index(['applicant_id', 'status']);
        });

        Schema::create('job_application_workers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('farm_job_id')->constrained()->restrictOnDelete(); // copied, so the unique key below works
            $table->foreignId('worker_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('active_slot')->nullable()->default(1);   // same as the application's
            $table->timestamps();

            $table->unique(['job_application_id', 'worker_id']);            // nobody twice on one roster
            $table->unique(['farm_job_id', 'worker_id', 'active_slot']);    // nobody in two live applications for a job
            $table->index('worker_id');                                     // "applications I am on"
        });

        Schema::create('wage_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('proposed_by_id')->constrained('users')->restrictOnDelete();
            $table->string('side', 6);                       // farmer | worker
            $table->decimal('amount', 10, 2);                // taka; decimal, never float, for money (like farm_jobs)
            $table->string('wage_basis', 10);                // daily | task | unit
            $table->string('unit_label', 50)->nullable();    // only for unit wages
            $table->string('task_scope', 12)->nullable();    // only for task wages: per_worker | whole_group
            $table->string('status', 10);                    // pending | accepted | superseded | rejected | withdrawn
            $table->unsignedTinyInteger('pending_slot')->nullable()->default(1);
            $table->foreignId('responded_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['job_application_id', 'pending_slot']); // at most one pending offer per application
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->unique()->constrained()->restrictOnDelete(); // one booking per application
            $table->foreignId('farm_job_id')->constrained()->restrictOnDelete();
            $table->foreignId('farmer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('applicant_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('worker_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('group_name', 100)->nullable();
            $table->foreignId('wage_offer_id')->constrained()->restrictOnDelete(); // the accepted offer
            // Snapshot of the agreed terms: editing the job later never changes these.
            $table->unsignedSmallInteger('headcount');
            $table->decimal('wage_amount', 10, 2);
            $table->string('wage_basis', 10);
            $table->string('unit_label', 50)->nullable();
            $table->string('task_scope', 12)->nullable();
            $table->date('work_date');
            $table->string('status', 10);                    // confirmed (cancelling is not in F21's scope)
            $table->timestamp('confirmed_at');
            $table->timestamps();

            $table->index(['farm_job_id', 'status']);        // remaining capacity = required - SUM(headcount)
            $table->index('applicant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('wage_offers');
        Schema::dropIfExists('job_application_workers');
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('worker_group_members');
        Schema::dropIfExists('worker_groups');
    }
};
