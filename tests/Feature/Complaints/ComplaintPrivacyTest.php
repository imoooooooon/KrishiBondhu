<?php

namespace Tests\Feature\Complaints;

use App\Models\Complaint;
use App\Models\Role;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F22: a complaint is private to the person who wrote it and administrators without a conflict of interest. */
class ComplaintPrivacyTest extends TestCase
{
    use ComplaintHelpers, RefreshDatabase;

    public function test_the_complainant_lists_and_opens_only_their_own_complaints(): void
    {
        [$farmer, $job, $worker, $booking] = $this->booked();
        $mine = $this->complaintAbout($worker, $job, $booking);
        $farmersOwn = $this->complaintAbout($farmer, $job);

        $this->actingAs($worker)->get(route('complaints.index'))->assertOk()
            ->assertSee($mine->reference())->assertDontSee($farmersOwn->reference());
        $this->actingAs($worker)->get(route('complaints.show', $mine))->assertOk();
    }

    public function test_the_job_owner_the_group_leader_and_other_users_cannot_see_someone_elses_complaint(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer);
        [$leader, $member] = [$this->worker('Leader'), $this->worker('Member')];
        $group = $this->groupLedBy($leader, $member);
        $this->applyAsGroup($leader, $group, $job, [$member])->assertSessionHasNoErrors();
        $application = $this->latestApplication();
        $this->farmerSays($farmer, $application, 'accept');
        $this->confirm($farmer, $application)->assertSessionHasNoErrors();
        $complaint = $this->complaintAbout($member, $job, $application->fresh()->booking);
        $complaint->forceFill(['subject' => 'Leader kept part of my wage'])->save();

        foreach ([$farmer, $leader, $this->worker('Stranger'), $this->farmer()] as $other) {
            $this->actingAs($other)->get(route('complaints.show', $complaint))->assertNotFound();
            $this->actingAs($other)->get(route('complaints.index'))->assertOk()->assertDontSee('Leader kept part of my wage');
            $this->actingAs($other)->get(route('admin.complaints.show', $complaint))->assertNotFound();
            $this->actingAs($other)->get(route('admin.complaints.index'))->assertForbidden();
        }
        // The pages the farmer and leader can open do not mention it either.
        $this->actingAs($farmer)->get(route('bookings.show', $complaint->booking))->assertOk()->assertDontSee('Leader kept part of my wage');
        $this->actingAs($leader)->get(route('worker.applications.show', $application))->assertOk()->assertDontSee('Leader kept part of my wage');
    }

    public function test_an_administrator_reviews_complaints_but_not_one_about_a_job_they_take_part_in(): void
    {
        [$farmer, $job, $worker, $booking] = $this->booked();
        $complaint = $this->complaintAbout($worker, $job, $booking);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.complaints.index'))->assertOk()->assertSee($complaint->subject);
        $this->actingAs($admin)->get(route('admin.complaints.show', $complaint))->assertOk()
            ->assertSee($complaint->description)->assertSee($worker->phone)->assertSee($booking->reference());
        // The administrator uses the admin pages; the complainant's own page stays the complainant's.
        $this->actingAs($admin)->get(route('complaints.show', $complaint))->assertNotFound();

        // An administrator who is also the job's farmer is involved: the complaint is hidden from their list and refused.
        $farmer->roles()->attach(Role::where('slug', Role::ADMIN)->value('id'));
        $farmer->refresh();
        $this->actingAs($farmer)->get(route('admin.complaints.index'))->assertOk()->assertDontSee($complaint->subject);
        $this->actingAs($farmer)->get(route('admin.complaints.show', $complaint))->assertForbidden()->assertDontSee($complaint->description);
    }

    public function test_untrusted_text_is_escaped_on_every_page(): void
    {
        [, $job, $worker, $booking] = $this->booked();
        $script = '<script>alert(1)</script>';
        $this->complain($worker, ['booking_id' => $booking->id], ['subject' => $script, 'description' => $script])->assertSessionHasNoErrors();
        $complaint = Complaint::sole();
        $admin = $this->admin();
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_UNDER_REVIEW, $script)->assertSessionHasNoErrors();

        foreach ([
            [$worker, route('complaints.index')], [$worker, route('complaints.show', $complaint)],
            [$admin, route('admin.complaints.index')], [$admin, route('admin.complaints.show', $complaint)],
        ] as [$user, $url]) {
            $this->actingAs($user)->get($url)->assertOk()->assertDontSee($script, false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        }
    }

    public function test_the_complaint_stays_intact_because_its_job_booking_and_people_cannot_be_deleted(): void
    {
        [$farmer, $job, $worker, $booking] = $this->booked();
        $complaint = $this->complaintAbout($worker, $job, $booking);

        foreach ([fn () => $booking->delete(), fn () => $job->delete(), fn () => $worker->delete(), fn () => $complaint->delete()] as $delete) {
            try {
                $delete();
                $this->fail('the database must refuse the delete');
            } catch (QueryException $e) {
                $this->assertStringContainsString('foreign key constraint fails', $e->getMessage());
            }
        }
        $this->assertNotNull($complaint->fresh()?->booking);

        // A closed or past job no longer has a public page: the worker's complaint still shows it, without a dead link.
        $job->forceFill(['status' => 'closed'])->save();
        $this->actingAs($worker)->get(route('complaints.show', $complaint))->assertOk()
            ->assertSee($job->title)->assertDontSee(route('jobs.show', $job), false)->assertSee(route('bookings.show', $booking), false);
    }
}
