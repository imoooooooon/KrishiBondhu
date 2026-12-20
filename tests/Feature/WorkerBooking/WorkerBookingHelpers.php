<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\Booking;
use App\Models\FarmJob;
use App\Models\JobApplication;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkerGroup;
use Illuminate\Testing\TestResponse;

/** Shared set-up for the F21 tests: accounts, jobs, groups, and the HTTP requests each actor sends. */
trait WorkerBookingHelpers
{
    protected function farmer(): User
    {
        return User::factory()->withRoles(Role::FARMER)->create();
    }

    protected function worker(string $name = 'Worker'): User
    {
        return User::factory()->withRoles(Role::WORKER)->create(['name' => $name]);
    }

    protected function job(User $farmer, array $attributes = []): FarmJob
    {
        return FarmJob::factory()->for($farmer, 'farmer')->create(array_merge([
            'required_workers' => 5, 'proposed_wage' => '700', 'wage_basis' => 'daily',
        ], $attributes))->fresh();
    }

    protected function groupLedBy(User $leader, User ...$members): WorkerGroup
    {
        return WorkerGroup::factory()->for($leader, 'leader')->withActiveMembers(...$members)->create();
    }

    /** @return array<string, mixed> */
    protected function wage(string $amount = '700', string $basis = 'daily', array $extra = []): array
    {
        return array_merge(['amount' => $amount, 'wage_basis' => $basis, 'unit_label' => '', 'task_scope' => ''], $extra);
    }

    protected function applyAlone(User $worker, FarmJob $job, array $form = []): TestResponse
    {
        return $this->actingAs($worker)->post(route('jobs.applications.store', $job), array_merge($this->wage(), $form));
    }

    /** @param  list<User>  $members */
    protected function applyAsGroup(User $leader, WorkerGroup $group, FarmJob $job, array $members, bool $leaderWorks = true, array $form = []): TestResponse
    {
        return $this->actingAs($leader)->post(route('jobs.applications.store', $job), array_merge($this->wage(), [
            'worker_group_id' => $group->id,
            'member_ids' => array_map(fn (User $member) => $member->id, $members),
            'leader_works' => $leaderWorks ? '1' : '0',
        ], $form));
    }

    protected function latestApplication(): JobApplication
    {
        return JobApplication::query()->latest('id')->firstOrFail();
    }

    /** The farmer's answer on the application page. */
    protected function farmerSays(User $farmer, JobApplication $application, string $action, array $form = []): TestResponse
    {
        return $this->actingAs($farmer)->patch(
            route('farmer.jobs.applications.update', [$application->farm_job_id, $application]),
            array_merge(['action' => $action, 'offer_id' => $application->pendingOffer()?->id], $form),
        );
    }

    /** The applicant's (or group leader's) answer on the application page. */
    protected function workerSays(User $worker, JobApplication $application, string $action, array $form = []): TestResponse
    {
        return $this->actingAs($worker)->patch(
            route('worker.applications.update', $application),
            array_merge(['action' => $action, 'offer_id' => $application->pendingOffer()?->id], $form),
        );
    }

    protected function confirm(User $farmer, JobApplication $application): TestResponse
    {
        return $this->actingAs($farmer)->post(route('farmer.jobs.bookings.store', $application->farm_job_id), ['application_id' => $application->id]);
    }

    /** A confirmed booking of one worker, made through the real pages. */
    protected function booking(User $farmer, User $worker, ?FarmJob $job = null, array $wage = []): Booking
    {
        $this->applyAlone($worker, $job ?? $this->job($farmer), $wage)->assertSessionHasNoErrors();
        $application = $this->latestApplication();
        $this->farmerSays($farmer, $application, 'accept')->assertSessionHasNoErrors();
        $this->confirm($farmer, $application)->assertSessionHasNoErrors();

        return Booking::query()->where('job_application_id', $application->id)->sole();
    }

    /** Apply alone and have the farmer accept the worker's opening wage: the application is "agreed". */
    protected function agreedApplication(User $farmer, FarmJob $job, User $worker): JobApplication
    {
        $this->applyAlone($worker, $job)->assertSessionHasNoErrors();
        $application = $this->latestApplication();
        $this->farmerSays($farmer, $application, 'accept')->assertSessionHasNoErrors();

        return $application->fresh();
    }
}
