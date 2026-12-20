<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\Booking;
use App\Models\JobApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F21: a worker has at most one confirmed booking per work date. The race is in BookingConcurrencyTest. */
class DoubleBookingTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    public function test_a_worker_booked_meanwhile_cannot_be_confirmed_on_a_second_job_that_day(): void
    {
        [$first, $second, $worker] = [$this->farmer(), $this->farmer(), $this->worker('Karim')];
        // Both wages are agreed before either farmer confirms: applying to several jobs stays allowed.
        $one = $this->agreedApplication($first, $this->job($first), $worker);
        $two = $this->agreedApplication($second, $this->job($second), $worker);
        $this->confirm($first, $one)->assertSessionHasNoErrors();

        $this->confirm($second, $two)->assertSessionHasErrors(['booking' => 'Already booked on another job on this date: Karim. Nothing was saved.']);

        $this->assertSame(1, Booking::count());
        $this->assertSame(JobApplication::STATUS_AGREED, $two->fresh()->status);
        $this->actingAs($second)->get(route('farmer.jobs.applications.show', [$two->farm_job_id, $two]))->assertOk()
            ->assertSee('Karim cannot be booked for this job')
            ->assertDontSee(route('farmer.jobs.bookings.store', $two->farm_job_id), false); // no Confirm button
    }

    public function test_the_same_worker_can_be_booked_on_different_dates(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker()];
        $job = $this->job($farmer);
        $nextDay = $this->job($farmer, ['work_date' => $job->work_date->copy()->addDay()]);

        $this->confirm($farmer, $this->agreedApplication($farmer, $job, $worker))->assertSessionHasNoErrors();
        $this->confirm($farmer, $this->agreedApplication($farmer, $nextDay, $worker))->assertSessionHasNoErrors();

        $this->assertSame(2, Booking::count());
    }

    public function test_a_booked_worker_cannot_apply_for_another_job_that_day(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker('Karim')];
        $this->confirm($farmer, $this->agreedApplication($farmer, $this->job($farmer), $worker));

        $this->applyAlone($worker, $this->job($this->farmer()))->assertSessionHasErrors('members');

        $this->assertSame(1, JobApplication::count());
    }

    public function test_one_busy_member_stops_the_whole_group_and_only_that_member_is_named(): void
    {
        [$farmer, $other] = [$this->farmer(), $this->farmer()];
        [$leader, $busy, $free] = [$this->worker('Leader'), $this->worker('Busy Babul'), $this->worker('Free Faruk')];
        $group = $this->groupLedBy($leader, $busy, $free);
        $job = $this->job($farmer);
        $this->applyAsGroup($leader, $group, $job, [$busy, $free])->assertSessionHasNoErrors();
        $application = $this->latestApplication();
        $this->farmerSays($farmer, $application, 'accept');
        $this->confirm($other, $this->agreedApplication($other, $this->job($other), $busy))->assertSessionHasNoErrors();

        $this->confirm($farmer, $application)->assertSessionHasErrors(['booking' => 'Already booked on another job on this date: Busy Babul. Nothing was saved.']);
        $this->assertSame(0, $job->bookedWorkers());
    }

    public function test_a_leader_who_only_represents_the_group_is_not_busy(): void
    {
        $farmer = $this->farmer();
        [$leader, $member] = [$this->worker(), $this->worker()];
        $this->applyAsGroup($leader, $this->groupLedBy($leader, $member), $this->job($farmer), [$member], leaderWorks: false);
        $application = $this->latestApplication();
        $this->farmerSays($farmer, $application, 'accept');
        $this->confirm($farmer, $application)->assertSessionHasNoErrors();

        $this->confirm($farmer, $this->agreedApplication($farmer, $this->job($farmer), $leader))->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::count());
    }
}
