<?php

namespace Tests\Feature\Complaints;

use App\Models\Complaint;
use App\Models\ComplaintUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** F22: administrators respond and move complaints submitted -> under review -> resolved, with a full history. */
class AdminComplaintReviewTest extends TestCase
{
    use ComplaintHelpers, RefreshDatabase;

    public function test_review_then_resolve_records_each_step_and_the_worker_sees_the_answers(): void
    {
        [, $job, $worker, $booking] = $this->booked();
        $complaint = $this->complaintAbout($worker, $job, $booking);
        $admin = $this->admin();

        Carbon::setTestNow('2026-12-08 10:00:00');
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_UNDER_REVIEW, null)
            ->assertRedirect(route('admin.complaints.show', $complaint))->assertSessionHasNoErrors();
        Carbon::setTestNow('2026-12-08 11:00:00');
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_UNDER_REVIEW, 'We called the farmer and asked for the payment slip.')->assertSessionHasNoErrors();
        Carbon::setTestNow('2026-12-09 09:30:00');
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_RESOLVED, 'The farmer paid the remaining 350 taka on 9 December.')->assertSessionHasNoErrors();
        Carbon::setTestNow();

        $complaint->refresh();
        $this->assertSame([Complaint::STATUS_RESOLVED, 4, '2026-12-09 09:30:00'],
            [$complaint->status, $complaint->version, $complaint->resolved_at->toDateTimeString()]);
        $this->assertSame([
            [$worker->id, null, 'submitted', null],
            [$admin->id, 'submitted', 'under_review', null],
            [$admin->id, 'under_review', 'under_review', 'We called the farmer and asked for the payment slip.'],
            [$admin->id, 'under_review', 'resolved', 'The farmer paid the remaining 350 taka on 9 December.'],
        ], ComplaintUpdate::orderBy('id')->get()->map(fn ($u) => [$u->actor_id, $u->from_status, $u->to_status, $u->response])->all());
        $this->assertSame(['2026-12-08 10:00:00', '2026-12-08 11:00:00', '2026-12-09 09:30:00'],
            ComplaintUpdate::orderBy('id')->skip(1)->take(3)->get()->map(fn ($u) => $u->created_at->toDateTimeString())->all());

        $this->actingAs($worker)->get(route('complaints.show', $complaint))->assertOk()
            ->assertSeeInOrder(['Complaint sent', 'Status changed: Submitted → Under review', 'Response added',
                'We called the farmer', 'Status changed: Under review → Resolved', 'The farmer paid the remaining 350 taka'])
            ->assertDontSee($admin->name); // the complainant sees "Administrator", not the administrator's name
        $this->actingAs($worker)->get(route('complaints.index'))->assertSee('Resolved');
    }

    public function test_an_administrator_can_resolve_a_submitted_complaint_directly_with_an_explanation(): void
    {
        [$farmer, $job] = $this->booked();
        $complaint = $this->complaintAbout($farmer, $job);

        $this->adminUpdates($this->admin(), $complaint, Complaint::STATUS_RESOLVED, 'Not upheld: the worker was paid as agreed.')->assertSessionHasNoErrors();

        $this->assertSame(Complaint::STATUS_RESOLVED, $complaint->fresh()->status);
    }

    public function test_resolving_needs_a_response_and_a_response_only_update_needs_text(): void
    {
        [, $job, $worker] = $this->booked();
        $complaint = $this->complaintAbout($worker, $job);
        $admin = $this->admin();

        $this->adminUpdates($admin, $complaint, Complaint::STATUS_RESOLVED, '')->assertSessionHasErrors('response');
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_RESOLVED, '   ')->assertSessionHasErrors('response');
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_UNDER_REVIEW, null)->assertSessionHasNoErrors();
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_UNDER_REVIEW, '')->assertSessionHasErrors('response'); // no change at all
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_UNDER_REVIEW, str_repeat('x', 5001))->assertSessionHasErrors('response');

        $this->assertSame([Complaint::STATUS_UNDER_REVIEW, 2, 2], [$complaint->fresh()->status, $complaint->fresh()->version, ComplaintUpdate::count()]);
    }

    public function test_invalid_transitions_are_refused(): void
    {
        [, $job, $worker] = $this->booked();
        $complaint = $this->complaintAbout($worker, $job);
        $admin = $this->admin();

        $this->adminUpdates($admin, $complaint, Complaint::STATUS_SUBMITTED, 'Back to the start')->assertSessionHasErrors('status');
        $this->adminUpdates($admin, $complaint, 'rejected', 'Rejected')->assertSessionHasErrors('status');
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_RESOLVED, 'Done.')->assertSessionHasNoErrors();

        // Resolved is final: no further status or response.
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_UNDER_REVIEW, 'Reopening')->assertSessionHasErrors('status');
        $this->adminUpdates($admin, $complaint, Complaint::STATUS_RESOLVED, 'Another note')->assertSessionHasErrors('status');
        $this->actingAs($admin)->get(route('admin.complaints.show', $complaint))->assertOk()->assertDontSee('Save update');

        $this->assertSame([Complaint::STATUS_RESOLVED, 2], [$complaint->fresh()->status, ComplaintUpdate::count()]);
    }

    public function test_people_who_are_not_administrators_cannot_respond(): void
    {
        [$farmer, $job, $worker] = $this->booked();
        $complaint = $this->complaintAbout($worker, $job);

        foreach ([$worker, $farmer, $this->worker('Stranger')] as $user) {
            $this->adminUpdates($user, $complaint, Complaint::STATUS_RESOLVED, 'I resolve my own complaint')->assertNotFound();
        }
        $this->app['auth']->forgetGuards();
        $this->patch(route('admin.complaints.update', $complaint), ['version' => 1, 'status' => 'resolved', 'response' => 'x'])->assertRedirect(route('login'));

        $this->assertSame([Complaint::STATUS_SUBMITTED, 1], [$complaint->fresh()->status, ComplaintUpdate::count()]);
    }

    public function test_an_administrator_cannot_handle_a_complaint_they_are_involved_in_but_another_can(): void
    {
        [$farmer, $job, $worker, $booking] = $this->booked();
        $farmerAdmin = $this->admin();
        $workerAdmin = $this->admin();
        $farmer->roles()->attach($farmerAdmin->roles->first()->id);   // the job's farmer is also an administrator
        $worker->roles()->attach($workerAdmin->roles->first()->id);   // so is the booked worker
        $aboutFarmer = $this->complaintAbout($worker, $job, $booking);
        $byFarmer = $this->complaintAbout($farmer, $job);

        $this->adminUpdates($farmer->fresh(), $aboutFarmer, Complaint::STATUS_RESOLVED, 'Nothing wrong here')->assertForbidden();
        $this->adminUpdates($worker->fresh(), $aboutFarmer, Complaint::STATUS_RESOLVED, 'Upheld')->assertForbidden();   // own complaint
        $this->adminUpdates($farmer->fresh(), $byFarmer, Complaint::STATUS_RESOLVED, 'Upheld')->assertForbidden();      // own complaint
        $this->assertSame(2, ComplaintUpdate::count());

        // An uninvolved administrator handles them.
        $this->adminUpdates($farmerAdmin, $aboutFarmer, Complaint::STATUS_UNDER_REVIEW, null)->assertSessionHasNoErrors();
        $this->assertSame(Complaint::STATUS_UNDER_REVIEW, $aboutFarmer->fresh()->status);
    }

    public function test_a_stale_form_is_refused_and_the_newer_update_is_kept(): void
    {
        [, $job, $worker] = $this->booked();
        $complaint = $this->complaintAbout($worker, $job);
        [$first, $second] = [$this->admin(), $this->admin()];

        // Both administrators open the complaint at version 1. The first one resolves it.
        $this->adminUpdates($first, $complaint, Complaint::STATUS_RESOLVED, 'Paid in full on 8 December.', 1)->assertSessionHasNoErrors();

        // The second one's form, still at version 1, must not overwrite that.
        $this->adminUpdates($second, $complaint, Complaint::STATUS_UNDER_REVIEW, 'Looking into it', 1)
            ->assertRedirect(route('admin.complaints.show', $complaint))
            ->assertSessionHasErrors(['version' => 'This complaint changed after you opened it. Nothing was saved. Read the latest update below, then answer again.']);

        $this->assertSame([Complaint::STATUS_RESOLVED, 2], [$complaint->fresh()->status, $complaint->fresh()->version]);
        $this->assertSame([null, 'Paid in full on 8 December.'], ComplaintUpdate::orderBy('id')->pluck('response')->all());

        // The same applies to two "under review" answers: the second must reload first.
        $other = $this->complaintAbout($worker, $job);
        $this->adminUpdates($first, $other, Complaint::STATUS_UNDER_REVIEW, 'First answer', 1)->assertSessionHasNoErrors();
        $this->adminUpdates($second, $other, Complaint::STATUS_UNDER_REVIEW, 'Second answer', 1)->assertSessionHasErrors('version');
        $this->adminUpdates($second, $other, Complaint::STATUS_UNDER_REVIEW, 'Second answer', 2)->assertSessionHasNoErrors();
        $this->assertSame(['First answer', 'Second answer'], $other->updates()->whereNotNull('response')->pluck('response')->all());
    }

    public function test_the_list_filters_by_status_and_the_dashboard_counts_what_needs_action(): void
    {
        [, $job, $worker] = $this->booked();
        $admin = $this->admin();
        $open = $this->complaintAbout($worker, $job);
        $open->forceFill(['subject' => 'Still open'])->save();
        $done = $this->complaintAbout($worker, $job);
        $done->forceFill(['subject' => 'Already handled'])->save();
        $this->adminUpdates($admin, $done, Complaint::STATUS_RESOLVED, 'Handled.')->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('admin.complaints.index'))->assertSee('Still open')->assertDontSee('Already handled');
        $this->actingAs($admin)->get(route('admin.complaints.index', ['status' => 'resolved']))->assertSee('Already handled')->assertDontSee('Still open');
        $this->actingAs($admin)->get(route('admin.complaints.index', ['status' => 'all']))->assertSee('Already handled')->assertSee('Still open');
        $this->actingAs($admin)->get(route('admin.complaints.index', ['status' => 'nonsense']))->assertOk()->assertSee('Still open');
        $this->actingAs($admin)->get(route('dashboard'))->assertSee('1 complaint needs an administrator’s action.')->assertSee(route('admin.complaints.index'), false);
        $this->actingAs($worker)->get(route('dashboard'))->assertDontSee(route('admin.complaints.index'), false);
    }
}
