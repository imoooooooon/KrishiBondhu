<?php

namespace Tests\Feature\Complaints;

use App\Models\Complaint;
use App\Models\ComplaintUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** F22: who can complain about which job or booking, what is saved, and what the form can never set. */
class ComplaintSubmissionTest extends TestCase
{
    use ComplaintHelpers, RefreshDatabase;

    public function test_a_booked_worker_complains_about_their_booking_and_sees_it_submitted(): void
    {
        [$farmer, $job, $worker, $booking] = $this->booked();

        $this->actingAs($worker)->get(route('bookings.show', $booking))->assertSee(route('complaints.create', ['booking' => $booking->id]), false);
        $this->actingAs($worker)->get(route('complaints.create', ['booking' => $booking->id]))->assertOk()->assertSee($booking->reference());

        $response = $this->complain($worker, ['booking_id' => $booking->id]);

        $complaint = Complaint::sole();
        $response->assertRedirect(route('complaints.show', $complaint));
        $this->assertSame([$worker->id, Complaint::ROLE_WORKER, $job->id, $booking->id, Complaint::STATUS_SUBMITTED, 1],
            [$complaint->complainant_id, $complaint->complainant_role, $complaint->farm_job_id, $complaint->booking_id, $complaint->status, $complaint->version]);

        $created = ComplaintUpdate::sole();
        $this->assertSame([$worker->id, null, Complaint::STATUS_SUBMITTED, null],
            [$created->actor_id, $created->from_status, $created->to_status, $created->response]);

        $this->actingAs($worker)->get(route('complaints.show', $complaint))->assertOk()
            ->assertSee('Wage not paid in full')->assertSee('Submitted')->assertSee($booking->reference());
    }

    public function test_the_farmer_who_owns_the_job_complains_about_the_job_or_one_of_its_bookings(): void
    {
        [$farmer, $job, , $booking] = $this->booked();

        $this->actingAs($farmer)->get(route('farmer.jobs.show', $job))->assertSee(route('complaints.create', ['job' => $job->id]), false);
        $this->complain($farmer, ['job_id' => $job->id])->assertSessionHasNoErrors();
        $this->complain($farmer, ['booking_id' => $booking->id])->assertSessionHasNoErrors();

        $this->assertSame([[null, 'farmer'], [$booking->id, 'farmer']],
            Complaint::orderBy('id')->get()->map(fn (Complaint $c) => [$c->booking_id, $c->complainant_role])->all());
    }

    public function test_a_worker_who_applied_but_was_never_booked_can_complain_about_the_job_but_not_a_booking(): void
    {
        [$farmer, $job, , $booking] = $this->booked();
        $applicant = $this->worker('Rejected applicant');
        $this->applyAlone($applicant, $job)->assertSessionHasNoErrors();
        $this->farmerSays($farmer, $this->latestApplication(), 'reject')->assertSessionHasNoErrors();

        $this->complain($applicant, ['job_id' => $job->id])->assertSessionHasNoErrors();
        $this->complain($applicant, ['booking_id' => $booking->id])->assertNotFound();

        $this->assertSame(1, Complaint::count());
    }

    public function test_group_members_on_the_roster_can_complain_even_after_leaving_the_group_but_other_members_cannot(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer);
        [$leader, $onRoster, $leftOut] = [$this->worker('Leader'), $this->worker('On roster'), $this->worker('Left out')];
        $group = $this->groupLedBy($leader, $onRoster, $leftOut);
        $this->applyAsGroup($leader, $group, $job, [$onRoster])->assertSessionHasNoErrors();
        $application = $this->latestApplication();
        $this->farmerSays($farmer, $application, 'accept')->assertSessionHasNoErrors();
        $this->confirm($farmer, $application)->assertSessionHasNoErrors();
        $booking = $application->fresh()->booking;

        // The member leaves the group after the booking: the copied roster still records that they worked.
        $this->actingAs($onRoster)->delete(route('worker.groups.members.destroy', [$group, $group->membershipOf($onRoster)]))->assertSessionHasNoErrors();

        $this->complain($leader, ['booking_id' => $booking->id])->assertSessionHasNoErrors();
        $this->complain($onRoster, ['booking_id' => $booking->id])->assertSessionHasNoErrors();
        $this->complain($leftOut, ['booking_id' => $booking->id])->assertNotFound();
        $this->complain($leftOut, ['job_id' => $job->id])->assertNotFound(); // in the group, but never on this job's roster

        $this->assertSame([$leader->id, $onRoster->id], Complaint::orderBy('id')->pluck('complainant_id')->all());
    }

    public function test_someone_with_no_part_in_the_job_or_booking_gets_404_and_nothing_is_saved(): void
    {
        [, $job, , $booking] = $this->booked();
        $stranger = $this->worker('Stranger');
        $otherFarmer = $this->farmer();

        foreach ([$stranger, $otherFarmer, $this->admin()] as $user) {
            $this->actingAs($user)->get(route('complaints.create', ['booking' => $booking->id]))->assertNotFound();
            $this->actingAs($user)->get(route('complaints.create', ['job' => $job->id]))->assertNotFound();
            $this->complain($user, ['booking_id' => $booking->id])->assertNotFound();
            $this->complain($user, ['job_id' => $job->id])->assertNotFound();
        }
        $this->complain($stranger, ['booking_id' => 999999])->assertNotFound();
        $this->complain($stranger, [])->assertNotFound();
        $this->app['auth']->forgetGuards(); // as a guest
        $this->post(route('complaints.store'), ['job_id' => $job->id])->assertRedirect(route('login'));

        $this->assertSame(0, Complaint::count());
    }

    public function test_a_booking_cannot_be_paired_with_a_different_job(): void
    {
        [$farmer, $job, $worker, $booking] = $this->booked();
        $otherJob = $this->job($farmer, ['title' => 'Another job of the same farmer']);

        // Even the farmer, who owns both jobs, cannot attach the booking to the other job.
        $this->complain($farmer, ['booking_id' => $booking->id, 'job_id' => $otherJob->id])->assertNotFound();
        $this->complain($worker, ['booking_id' => $booking->id, 'job_id' => $otherJob->id])->assertNotFound();
        $this->assertSame(0, Complaint::count());

        // With the matching job (or none) the job is the booking's own.
        $this->complain($worker, ['booking_id' => $booking->id, 'job_id' => $job->id])->assertSessionHasNoErrors();
        $this->assertSame($job->id, Complaint::sole()->farm_job_id);
    }

    public function test_subject_and_description_are_required_and_limited(): void
    {
        [, $job, $worker] = $this->booked();

        $this->complain($worker, ['job_id' => $job->id], ['subject' => '', 'description' => ''])->assertSessionHasErrors(['subject', 'description']);
        $this->complain($worker, ['job_id' => $job->id], ['subject' => str_repeat('a', 151), 'description' => str_repeat('b', 5001)])
            ->assertSessionHasErrors(['subject', 'description']);
        $this->complain($worker, ['job_id' => $job->id], ['submission_token' => 'not-a-uuid'])->assertSessionHasErrors('submission_token');
        $this->assertSame(0, Complaint::count());

        $this->complain($worker, ['job_id' => $job->id], ['subject' => str_repeat('a', 150), 'description' => str_repeat('b', 5000)])->assertSessionHasNoErrors();
        $this->assertSame(1, Complaint::count());
    }

    public function test_privileged_fields_in_the_form_are_ignored(): void
    {
        [$farmer, $job, $worker] = $this->booked();
        $admin = $this->admin();

        $this->complain($worker, ['job_id' => $job->id], [
            'complainant_id' => $farmer->id, 'complainant_role' => 'farmer', 'status' => 'resolved', 'version' => 9,
            'response' => 'Handled', 'actor_id' => $admin->id, 'resolved_at' => now()->toDateTimeString(),
        ])->assertSessionHasNoErrors();

        $complaint = Complaint::sole();
        $this->assertSame([$worker->id, 'worker', 'submitted', 1, null],
            [$complaint->complainant_id, $complaint->complainant_role, $complaint->status, $complaint->version, $complaint->resolved_at]);
        $this->assertSame([[$worker->id, null]], ComplaintUpdate::all()->map(fn ($u) => [$u->actor_id, $u->response])->all());
    }

    public function test_the_same_form_sent_twice_makes_one_complaint_but_a_new_form_makes_another(): void
    {
        [, , $worker, $booking] = $this->booked();
        $token = (string) Str::uuid();

        $this->complain($worker, ['booking_id' => $booking->id], ['submission_token' => $token])->assertSessionHasNoErrors();
        $this->complain($worker, ['booking_id' => $booking->id], ['submission_token' => $token])
            ->assertRedirect(route('complaints.show', Complaint::sole()))
            ->assertSessionHas('status', 'This complaint was already sent. It was not sent twice.');
        $this->assertSame([1, 1], [Complaint::count(), ComplaintUpdate::count()]);

        // A separate incident is a separate complaint: there is no "one complaint per booking" rule.
        $this->complain($worker, ['booking_id' => $booking->id], ['subject' => 'Second problem'])->assertSessionHasNoErrors();
        $this->assertSame(2, Complaint::count());
    }

    public function test_the_form_without_a_job_or_booking_sends_the_person_to_their_list(): void
    {
        $this->actingAs($this->worker())->get(route('complaints.create'))->assertRedirect(route('complaints.index'));
    }
}
