<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\Booking;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** F21: either side cancels a confirmed booking, with a reason, until the day before the work. The race is in BookingConcurrencyTest. */
class BookingCancellationTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    public function test_cancelling_frees_the_place_the_day_and_the_application(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker('Karim')];
        $job = $this->job($farmer, ['required_workers' => 1]);
        $booking = $this->booking($farmer, $worker, $job);
        $this->assertSame(0, $job->remainingWorkers());

        $this->cancel($worker, $booking, 'I am ill and cannot come.')->assertRedirect(route('bookings.show', $booking))->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame([Booking::STATUS_CANCELLED, $worker->id, 'I am ill and cannot come.'], [$booking->status, $booking->cancelled_by_id, $booking->cancel_reason]);
        $this->assertNotNull($booking->cancelled_at);
        $this->assertSame(JobApplication::STATUS_CANCELLED, $booking->application->status);
        $this->assertSame(1, $job->remainingWorkers());
        $this->actingAs($farmer)->get(route('bookings.show', $booking))->assertOk()
            ->assertSee('This booking was cancelled')->assertSee('I am ill and cannot come.')
            ->assertDontSee(route('bookings.cancel', $booking), false);
        $this->actingAs($farmer)->get(route('farmer.jobs.applications.index', $job))->assertOk()->assertSee('Booking cancelled');

        // The worker is free that day: another job, and this same job again.
        $this->confirm($farmer, $this->agreedApplication($farmer, $this->job($farmer), $worker))->assertSessionHasNoErrors();
        $this->cancel($farmer, Booking::latest('id')->first())->assertSessionHasNoErrors();
        $this->confirm($farmer, $this->agreedApplication($farmer, $job, $worker))->assertSessionHasNoErrors();
        $this->assertSame(0, $job->remainingWorkers());
    }

    public function test_a_group_is_cancelled_whole_by_the_farmer_or_the_leader_but_not_by_a_member(): void
    {
        $farmer = $this->farmer();
        [$leader, $member] = [$this->worker('Leader'), $this->worker('Member')];
        $job = $this->job($farmer);
        $this->applyAsGroup($leader, $this->groupLedBy($leader, $member), $job, [$member]);
        $application = $this->latestApplication();
        $this->farmerSays($farmer, $application, 'accept');
        $this->confirm($farmer, $application);
        $booking = Booking::sole();

        $this->cancel($member, $booking)->assertForbidden();
        $this->cancel($this->farmer(), $booking)->assertNotFound();
        $this->actingAs($member)->get(route('bookings.show', $booking))->assertOk()->assertDontSee(route('bookings.cancel', $booking), false);
        $this->assertSame(2, $job->bookedWorkers());

        $this->cancel($leader, $booking)->assertSessionHasNoErrors();
        $this->assertSame(0, $job->bookedWorkers());
        $this->assertSame(0, $application->workers()->whereNotNull('active_slot')->count());
    }

    public function test_it_is_possible_until_the_day_before_the_work_and_only_once(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker()];
        $booking = $this->booking($farmer, $worker);

        $this->travelTo($booking->work_date->copy()->setTimezone('Asia/Dhaka')->startOfDay()->addMinute()); // just after midnight in Bangladesh
        $this->cancel($farmer, $booking)->assertSessionHasErrors(['booking' => 'A booking can be cancelled only until the day before the work date.']);

        $this->travelTo($booking->work_date->copy()->setTimezone('Asia/Dhaka')->startOfDay()->subMinute()); // the last minute of the day before
        $this->cancel($farmer, $booking, 'Heavy rain is expected.')->assertSessionHasNoErrors();
        $this->cancel($worker, $booking, 'A second reason.')->assertSessionHasErrors(['booking' => 'This booking was already cancelled.']);
        $this->assertSame('Heavy rain is expected.', $booking->fresh()->cancel_reason);
    }

    public function test_a_reason_is_required(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker()];
        $booking = $this->booking($farmer, $worker);

        foreach (['', '   ', 'no', str_repeat('x', 501)] as $reason) {
            $this->cancel($farmer, $booking, $reason)->assertSessionHasErrors('cancel_reason');
        }
        $this->assertFalse($booking->fresh()->isCancelled());
    }

    private function cancel(User $user, Booking $booking, string $reason = 'Plans have changed.'): TestResponse
    {
        return $this->actingAs($user)->post(route('bookings.cancel', $booking), ['cancel_reason' => $reason]);
    }
}
