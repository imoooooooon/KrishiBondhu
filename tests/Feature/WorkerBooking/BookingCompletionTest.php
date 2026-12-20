<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** F21: from the work date on, one side reports the work finished and the other side confirms it. */
class BookingCompletionTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    public function test_a_daily_wage_is_reported_by_one_side_and_confirmed_by_the_other(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker('Karim')];
        $booking = $this->booking($farmer, $worker);
        $this->report($worker, $booking)->assertSessionHasErrors(['booking' => 'The work can be reported finished from the work date on.']);

        $this->travelTo($booking->work_date->copy()->addHours(12));
        $this->agree($farmer, $booking)->assertSessionHasErrors(['booking' => 'Nobody has reported this work finished yet.']);
        $this->report($worker, $booking)->assertSessionHasNoErrors();
        $this->agree($worker, $booking)->assertSessionHasErrors(['booking' => 'You sent this report. The other side has to confirm it.']);
        $this->actingAs($farmer)->get(route('bookings.show', $booking))->assertOk()->assertSee('Karim said on')->assertSee('Yes, this is right');

        $this->agree($farmer, $booking)->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame(['700.00', $farmer->id, $worker->id], [$booking->final_wage, $booking->completed_by_id, $booking->completion_reported_by_id]);
        $this->assertSame(1, $booking->job->bookedWorkers(), 'a completed booking keeps its place');
        $this->actingAs($worker)->get(route('bookings.show', $booking))->assertOk()->assertSee('Completed')->assertSee('Final wage')
            ->assertDontSee(route('bookings.completion.store', $booking), false);
        $this->report($worker, $booking)->assertSessionHasErrors(['booking' => 'This work is already completed.']);
    }

    public function test_a_unit_wage_is_calculated_from_the_units_both_sides_agree_on(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker()];
        $booking = $this->booking($farmer, $worker, null, $this->wage('45.50', 'unit', ['unit_label' => 'bag']));
        $this->travelTo($booking->work_date->copy()->addHours(12));

        $this->report($worker, $booking)->assertSessionHasErrors('units_completed');
        foreach (['0', '-2', '1.234', '100000', 'ten'] as $invalid) {
            $this->report($worker, $booking, $invalid)->assertSessionHasErrors('units_completed');
        }
        $this->report($worker, $booking, '20')->assertSessionHasNoErrors();
        $this->actingAs($farmer)->get(route('bookings.show', $booking))->assertOk()->assertSee('20 bag')->assertSee('910.00');

        // The farmer counted fewer. Now it is the farmer's number, so the worker has to confirm it.
        $this->report($farmer, $booking, '18.5')->assertSessionHasNoErrors();
        $this->agree($farmer, $booking, '18.5')->assertSessionHasErrors('booking');
        // An old page still shows 20: nothing may be confirmed with it, or without a number.
        $this->agree($worker, $booking, '20')->assertSessionHasErrors(['booking' => 'The number of units was changed. Check it and confirm again.']);
        $this->agree($worker, $booking)->assertSessionHasErrors('booking');
        $this->assertFalse($booking->fresh()->isCompleted());

        $this->agree($worker, $booking, '18.50')->assertSessionHasNoErrors();
        $this->assertSame(['18.50', '841.75'], [$booking->fresh()->units_completed, $booking->fresh()->final_wage]);
    }

    public function test_group_totals_follow_the_wage_basis(): void
    {
        foreach ([['600', 'daily', [], '1200.00'], ['900', 'task', ['task_scope' => 'per_worker'], '1800.00'], ['3000', 'task', ['task_scope' => 'whole_group'], '3000.00']] as [$amount, $basis, $extra, $total]) {
            $farmer = $this->farmer();
            [$leader, $member] = [$this->worker(), $this->worker()];
            $this->applyAsGroup($leader, $this->groupLedBy($leader, $member), $this->job($farmer), [$member], form: $this->wage($amount, $basis, $extra))->assertSessionHasNoErrors();
            $this->farmerSays($farmer, $this->latestApplication(), 'accept');
            $this->confirm($farmer, $this->latestApplication());
            $booking = Booking::latest('id')->first();

            $this->travelTo($booking->work_date->copy()->addHours(12));
            $this->report($member, $booking)->assertForbidden(); // a member only reads
            $this->report($this->worker(), $booking)->assertNotFound();
            $this->report($farmer, $booking)->assertSessionHasNoErrors();
            $this->agree($leader, $booking)->assertSessionHasNoErrors();
            $this->assertSame($total, $booking->fresh()->final_wage);
            $this->travelBack();
        }
    }

    public function test_a_cancelled_booking_cannot_be_finished(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker()];
        $booking = $this->booking($farmer, $worker);
        $this->actingAs($farmer)->post(route('bookings.cancel', $booking), ['cancel_reason' => 'Heavy rain is expected.']);

        $this->travelTo($booking->work_date->copy()->addHours(12));
        $this->report($worker, $booking)->assertSessionHasErrors(['booking' => 'This booking was already cancelled.']);
    }

    private function report(User $user, Booking $booking, ?string $units = null): TestResponse
    {
        return $this->actingAs($user)->post(route('bookings.completion.store', $booking), ['units_completed' => $units]);
    }

    private function agree(User $user, Booking $booking, ?string $units = null): TestResponse
    {
        return $this->actingAs($user)->patch(route('bookings.completion.update', $booking), ['units_completed' => $units]);
    }
}
