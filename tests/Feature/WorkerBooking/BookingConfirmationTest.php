<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\Booking;
use App\Models\JobApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** F21: the farmer confirms agreed applications; capacity is counted in workers and never exceeded. */
class BookingConfirmationTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    public function test_the_farmer_confirms_an_agreed_application_and_both_sides_see_the_booking(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer, ['required_workers' => 3]);
        $worker = $this->worker('Karim');
        $application = $this->agreedApplication($farmer, $job, $worker);

        $response = $this->confirm($farmer, $application);

        $booking = Booking::sole();
        $response->assertRedirect(route('bookings.show', $booking));
        $this->assertSame([$application->id, $farmer->id, $worker->id, 1, '700.00', 'daily', 'confirmed'],
            [$booking->job_application_id, $booking->farmer_id, $booking->applicant_id, $booking->headcount,
                $booking->wage_amount, $booking->wage_basis, $booking->status]);
        $this->assertSame($application->acceptedOffer()->id, $booking->wage_offer_id);
        $this->assertSame($job->work_date->toDateString(), $booking->work_date->toDateString());
        $this->assertSame(JobApplication::STATUS_CONFIRMED, $application->fresh()->status);
        $this->assertSame([1, 2], [$job->bookedWorkers(), $job->remainingWorkers()]);

        $this->actingAs($worker)->get(route('bookings.show', $booking))->assertOk()->assertSee('700.00')->assertSee('Karim');
        $this->actingAs($farmer)->get(route('bookings.index'))->assertOk()->assertSee($booking->reference());
        $this->actingAs($worker)->get(route('bookings.index'))->assertOk()->assertSee($booking->reference());
    }

    public function test_a_booking_cannot_be_confirmed_before_the_wage_is_agreed(): void
    {
        $farmer = $this->farmer();
        $this->applyAlone($this->worker(), $this->job($farmer));
        $application = $this->latestApplication();

        $this->confirm($farmer, $application)->assertSessionHasErrors('booking');

        $this->assertSame(0, Booking::count());
        $this->assertSame(JobApplication::STATUS_NEGOTIATING, $application->fresh()->status);
    }

    public function test_only_the_jobs_farmer_can_confirm(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer);
        $worker = $this->worker();
        $application = $this->agreedApplication($farmer, $job, $worker);
        $otherFarmer = $this->farmer();
        $otherJob = $this->job($otherFarmer);

        $this->confirm($worker, $application)->assertNotFound();
        $this->confirm($otherFarmer, $application)->assertNotFound();
        // Another farmer's own job URL with this application's id: the application is not on that job.
        $this->actingAs($otherFarmer)->post(route('farmer.jobs.bookings.store', $otherJob), ['application_id' => $application->id])->assertNotFound();

        $this->assertSame(0, Booking::count());
        $this->assertSame(JobApplication::STATUS_AGREED, $application->fresh()->status);
    }

    public function test_individual_and_group_bookings_consume_capacity_in_workers(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer, ['required_workers' => 4]);
        $this->confirm($farmer, $this->agreedApplication($farmer, $job, $this->worker()))->assertSessionHasNoErrors();

        [$leader, $a, $b] = [$this->worker(), $this->worker(), $this->worker()];
        $this->applyAsGroup($leader, $this->groupLedBy($leader, $a, $b), $job, [$a, $b])->assertSessionHasNoErrors();
        $group = $this->latestApplication();
        $this->farmerSays($farmer, $group, 'accept');
        $this->confirm($farmer, $group->fresh())->assertSessionHasNoErrors();

        $this->assertSame([2, 4, 0], [Booking::count(), $job->bookedWorkers(), $job->remainingWorkers()]);
        $this->assertSame(3, Booking::where('job_application_id', $group->id)->value('headcount'));
    }

    public function test_an_oversized_group_is_refused_without_partial_records(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer, ['required_workers' => 4]);
        [$leader, $a, $b] = [$this->worker(), $this->worker(), $this->worker()];
        $this->applyAsGroup($leader, $this->groupLedBy($leader, $a, $b), $job, [$a, $b])->assertSessionHasNoErrors();
        $group = $this->latestApplication();
        $this->farmerSays($farmer, $group, 'accept');

        // Two single workers are confirmed first: 2 places left, the group of 3 no longer fits.
        foreach ([$this->worker(), $this->worker()] as $single) {
            $this->confirm($farmer, $this->agreedApplication($farmer, $job, $single))->assertSessionHasNoErrors();
        }

        $this->confirm($farmer, $group->fresh())
            ->assertSessionHasErrors(['booking' => 'Only 2 place(s) are left, but this application has 3 worker(s). Nothing was booked.']);

        $this->assertNull(Booking::where('job_application_id', $group->id)->first());
        $this->assertSame([2, 2], [Booking::count(), $job->bookedWorkers()]);
        $this->assertSame(JobApplication::STATUS_AGREED, $group->fresh()->status);
        $this->assertSame(3, $group->workers()->count()); // the roster is untouched
    }

    public function test_confirming_twice_creates_one_booking(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer);
        $application = $this->agreedApplication($farmer, $job, $this->worker());

        $this->confirm($farmer, $application)->assertSessionHasNoErrors();
        $this->confirm($farmer, $application)->assertSessionHasErrors(['booking' => 'This application is already confirmed. Nothing new was booked.']);

        $this->assertSame(1, Booking::count());
        $this->assertSame(1, $job->bookedWorkers());
    }

    public function test_a_confirmed_booking_cannot_be_withdrawn_or_rejected(): void
    {
        $farmer = $this->farmer();
        $worker = $this->worker();
        $application = $this->agreedApplication($farmer, $this->job($farmer), $worker);
        $this->confirm($farmer, $application);

        $this->workerSays($worker, $application->fresh(), 'withdraw')->assertSessionHasErrors('application');
        $this->farmerSays($farmer, $application->fresh(), 'reject')->assertSessionHasErrors('application');
        $this->assertSame(JobApplication::STATUS_CONFIRMED, $application->fresh()->status);
    }

    public function test_closed_jobs_cannot_confirm_bookings(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer);
        $application = $this->agreedApplication($farmer, $job, $this->worker());
        $this->actingAs($farmer)->patch(route('farmer.jobs.close', $job));

        $this->confirm($farmer, $application)->assertSessionHasErrors('job');
        $this->assertSame(0, Booking::count());
    }

    public function test_confirmed_terms_do_not_change_when_the_job_is_edited(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer, ['required_workers' => 3]);
        $application = $this->agreedApplication($farmer, $job, $this->worker());
        $this->confirm($farmer, $application);

        $this->actingAs($farmer)->put(route('farmer.jobs.update', $job), $this->jobForm($job, [
            'proposed_wage' => '950', 'wage_basis' => 'unit', 'unit_label' => 'bag', 'required_workers' => 5,
        ]))->assertSessionHasNoErrors();

        $this->assertSame('950.00', $job->fresh()->proposed_wage);
        $booking = Booking::sole();
        $this->assertSame(['700.00', 'daily', null], [$booking->wage_amount, $booking->wage_basis, $booking->unit_label]);
    }

    public function test_job_edits_cannot_go_below_the_booked_headcount_or_move_a_booked_date(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer, ['required_workers' => 4]);
        foreach ([$this->worker(), $this->worker()] as $worker) {
            $this->confirm($farmer, $this->agreedApplication($farmer, $job, $worker));
        }

        $this->actingAs($farmer)->put(route('farmer.jobs.update', $job), $this->jobForm($job, ['required_workers' => 1]))
            ->assertSessionHasErrors(['required_workers' => '2 workers are already booked, so the number of workers needed cannot be lower.']);
        $this->actingAs($farmer)->put(route('farmer.jobs.update', $job), $this->jobForm($job, ['work_date' => Carbon::parse($job->work_date)->addDay()->toDateString()]))
            ->assertSessionHasErrors('work_date');
        $this->assertSame(4, $job->fresh()->required_workers);

        // Exactly the booked number is allowed, and then the job is full.
        $this->actingAs($farmer)->put(route('farmer.jobs.update', $job), $this->jobForm($job, ['required_workers' => 2]))->assertSessionHasNoErrors();
        $this->assertSame(0, $job->fresh()->remainingWorkers());
    }

    public function test_a_job_without_bookings_can_still_be_edited_freely(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer, ['required_workers' => 4]);
        $this->applyAlone($this->worker(), $job); // an application alone reserves nothing

        $newDate = Carbon::parse($job->work_date)->addDays(2)->toDateString();
        $this->actingAs($farmer)->put(route('farmer.jobs.update', $job), $this->jobForm($job, ['required_workers' => 1, 'work_date' => $newDate]))
            ->assertSessionHasNoErrors();
        $this->assertSame([1, $newDate], [$job->fresh()->required_workers, $job->fresh()->work_date->toDateString()]);
    }

    public function test_the_farmer_sees_places_left_and_strangers_cannot_open_a_booking(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer, ['required_workers' => 5]);
        [$leader, $member] = [$this->worker(), $this->worker()];
        $this->applyAsGroup($leader, $this->groupLedBy($leader, $member), $job, [$member]);
        $application = $this->latestApplication();
        $this->farmerSays($farmer, $application, 'accept');
        $this->confirm($farmer, $application->fresh());
        $booking = Booking::sole();

        $this->actingAs($farmer)->get(route('farmer.jobs.show', $job))->assertOk()->assertSee('2 of 5 workers are booked. 3 places left.');
        $this->actingAs($farmer)->get(route('farmer.jobs.applications.index', $job))->assertOk()->assertSee('Booking confirmed');
        $this->actingAs($member)->get(route('bookings.show', $booking))->assertOk();   // booked worker on the roster
        $this->actingAs($this->worker())->get(route('bookings.show', $booking))->assertNotFound();
        $this->actingAs($this->farmer())->get(route('bookings.show', $booking))->assertNotFound();
    }

    /** The F20 edit form, filled with the job's current values plus $changes. */
    private function jobForm($job, array $changes): array
    {
        return array_merge([
            'title' => $job->title, 'description' => $job->description, 'work_type' => $job->work_type,
            'location' => $job->location, 'work_date' => $job->work_date->toDateString(),
            'required_workers' => $job->required_workers, 'proposed_wage' => (string) $job->proposed_wage,
            'wage_basis' => $job->wage_basis, 'unit_label' => (string) $job->unit_label,
            'meal_details' => '', 'transport_details' => '',
        ], $changes);
    }
}
