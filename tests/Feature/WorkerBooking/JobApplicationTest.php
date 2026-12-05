<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\FarmJob;
use App\Models\JobApplication;
use App\Models\JobApplicationWorker;
use App\Models\Role;
use App\Models\User;
use App\Models\WageOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F21: applying for a farm job, alone or as a group leader. */
class JobApplicationTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    public function test_worker_applies_alone_with_a_wage_and_note(): void
    {
        $job = $this->job($this->farmer());
        $worker = $this->worker('Karim');

        $response = $this->applyAlone($worker, $job, $this->wage('650', 'daily', ['note' => 'I have a sickle.']));

        $application = $this->latestApplication();
        $response->assertRedirect(route('worker.applications.show', $application));
        $this->assertSame([$worker->id, null, 1, 'negotiating', 'I have a sickle.'],
            [$application->applicant_id, $application->group_name, $application->headcount, $application->status, $application->note]);
        $this->assertSame([$worker->id], $application->workers()->pluck('worker_id')->all());

        $offer = $application->pendingOffer();
        $this->assertSame(['worker', '650.00', 'daily', null, null, $worker->id],
            [$offer->side, $offer->amount, $offer->wage_basis, $offer->unit_label, $offer->task_scope, $offer->proposed_by_id]);

        $this->actingAs($worker)->get(route('worker.applications.show', $application))
            ->assertOk()->assertSee('Waiting for the other side to answer')->assertSee('650.00');
    }

    public function test_group_leader_applies_for_chosen_active_members_and_the_roster_is_stored(): void
    {
        $job = $this->job($this->farmer());
        [$leader, $a, $b, $c] = [$this->worker('Leader'), $this->worker('Asha'), $this->worker('Babul'), $this->worker('Chhobi')];
        $group = $this->groupLedBy($leader, $a, $b, $c);

        $this->applyAsGroup($leader, $group, $job, [$a, $b], leaderWorks: true, form: $this->wage('3000', 'task', ['task_scope' => 'whole_group']))
            ->assertSessionHasNoErrors();

        $application = $this->latestApplication();
        $this->assertSame([$group->id, $group->name, 3], [$application->worker_group_id, $application->group_name, $application->headcount]);
        $this->assertEqualsCanonicalizing([$leader->id, $a->id, $b->id], $application->workers()->pluck('worker_id')->all());
        $this->assertSame(['task', 'whole_group'], [$application->pendingOffer()->wage_basis, $application->pendingOffer()->task_scope]);

        // Later group changes (a member leaves, the group is renamed) never change what was sent to the farmer.
        $sentName = $group->name;
        $group->memberships()->where('worker_id', $a->id)->delete();
        $group->update(['name' => 'Renamed']);
        $fresh = $application->fresh();
        $this->assertSame([3, 3, $sentName], [$fresh->headcount, $fresh->workers()->count(), $fresh->group_name]);
    }

    public function test_a_leader_who_only_represents_the_group_is_not_on_the_roster(): void
    {
        $job = $this->job($this->farmer());
        [$leader, $a, $b] = [$this->worker(), $this->worker(), $this->worker()];
        $group = $this->groupLedBy($leader, $a, $b);

        $this->applyAsGroup($leader, $group, $job, [$a, $b], leaderWorks: false)->assertSessionHasNoErrors();

        $application = $this->latestApplication();
        $this->assertSame(2, $application->headcount);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $application->workers()->pluck('worker_id')->all());
        $this->assertSame($leader->id, $application->applicant_id);
    }

    public function test_invited_members_who_have_not_accepted_and_strangers_cannot_be_on_a_roster(): void
    {
        $job = $this->job($this->farmer());
        [$leader, $member, $invited, $stranger] = [$this->worker(), $this->worker(), $this->worker(), $this->worker()];
        $group = $this->groupLedBy($leader, $member);
        $this->actingAs($leader)->post(route('worker.groups.members.store', $group), ['phone' => $invited->phone]);

        $this->applyAsGroup($leader, $group, $job, [$member, $invited])->assertSessionHasErrors('members');
        $this->applyAsGroup($leader, $group, $job, [$member, $stranger])->assertSessionHasErrors('members');

        $this->assertSame(0, JobApplication::count());
        $this->assertSame(0, JobApplicationWorker::count());
    }

    public function test_only_the_leader_can_apply_for_a_group_and_an_empty_roster_is_refused(): void
    {
        $job = $this->job($this->farmer());
        [$leader, $member] = [$this->worker(), $this->worker()];
        $group = $this->groupLedBy($leader, $member);

        // A member sends the leader's group id (tampered form): not one of the member's own groups.
        $this->applyAsGroup($member, $group, $job, [$member])->assertSessionHasErrors('worker_group_id');
        // The leader neither works nor picks anyone.
        $this->applyAsGroup($leader, $group, $job, [], leaderWorks: false)->assertSessionHasErrors('members');
        // The same person twice in one roster.
        $this->actingAs($leader)->post(route('jobs.applications.store', $job), $this->wage() + [
            'worker_group_id' => $group->id, 'member_ids' => [$member->id, $member->id],
        ])->assertSessionHasErrors('member_ids.1');

        $this->assertSame(0, JobApplication::count());
    }

    public function test_invalid_wages_and_missing_unit_details_are_rejected(): void
    {
        $job = $this->job($this->farmer());
        $worker = $this->worker();

        $this->applyAlone($worker, $job, ['amount' => '0'])->assertSessionHasErrors('amount');
        $this->applyAlone($worker, $job, ['amount' => '-50'])->assertSessionHasErrors('amount');
        $this->applyAlone($worker, $job, ['amount' => '12.345'])->assertSessionHasErrors('amount');
        $this->applyAlone($worker, $job, ['amount' => '100000000'])->assertSessionHasErrors('amount');
        $this->applyAlone($worker, $job, ['amount' => ''])->assertSessionHasErrors('amount');
        $this->applyAlone($worker, $job, ['wage_basis' => 'hourly'])->assertSessionHasErrors('wage_basis');
        $this->applyAlone($worker, $job, $this->wage('20', 'unit'))->assertSessionHasErrors('unit_label');
        $this->applyAlone($worker, $job, ['task_scope' => 'everyone'])->assertSessionHasErrors('task_scope');

        $this->assertSame(0, JobApplication::count());
    }

    public function test_unit_and_task_terms_keep_only_the_details_that_belong_to_their_basis(): void
    {
        $job = $this->job($this->farmer());
        $worker = $this->worker();

        // A single worker's task wage is always "per worker", whatever the form says; the stray unit is dropped.
        $this->applyAlone($worker, $job, $this->wage('900', 'task', ['task_scope' => 'whole_group', 'unit_label' => 'bag']))->assertSessionHasNoErrors();
        $offer = $this->latestApplication()->pendingOffer();
        $this->assertSame(['task', null, WageOffer::SCOPE_PER_WORKER], [$offer->wage_basis, $offer->unit_label, $offer->task_scope]);

        $other = $this->worker();
        $this->applyAlone($other, $job, $this->wage('15', 'unit', ['unit_label' => 'sack', 'task_scope' => 'whole_group']))->assertSessionHasNoErrors();
        $offer = $this->latestApplication()->pendingOffer();
        $this->assertSame(['unit', 'sack', null], [$offer->wage_basis, $offer->unit_label, $offer->task_scope]);
        $this->assertNull($offer->estimate(1)); // a unit wage never gets a total
    }

    public function test_duplicate_applications_are_refused_and_a_person_is_in_one_live_application_per_job(): void
    {
        $job = $this->job($this->farmer());
        [$leader, $member] = [$this->worker(), $this->worker('Member Mitu')];
        $group = $this->groupLedBy($leader, $member);

        $this->applyAlone($member, $job)->assertSessionHasNoErrors();
        $this->applyAlone($member, $job)->assertSessionHasErrors('application');           // same worker again

        // The group cannot include Mitu while her own application is live; the message names her.
        $this->applyAsGroup($leader, $group, $job, [$member])
            ->assertSessionHasErrors(['members' => 'Already in another application for this job: Member Mitu']);
        $this->assertSame(1, JobApplication::count());

        // After she withdraws, she is free to be on the group's roster.
        $this->workerSays($member, $this->latestApplication(), 'withdraw')->assertSessionHasNoErrors();
        $this->applyAsGroup($leader, $group, $job, [$member])->assertSessionHasNoErrors();
        $this->assertSame(2, JobApplication::count());
    }

    public function test_closed_past_full_and_own_jobs_and_non_workers_cannot_apply(): void
    {
        $farmer = $this->farmer();
        $worker = $this->worker();

        $this->applyAlone($worker, FarmJob::factory()->for($farmer, 'farmer')->closed()->create())->assertSessionHasErrors('job');
        $this->applyAlone($worker, FarmJob::factory()->for($farmer, 'farmer')->past()->create())->assertSessionHasErrors('job');

        // Both roles: a farmer-worker cannot apply for their own job.
        $both = User::factory()->withRoles(Role::FARMER, Role::WORKER)->create();
        $this->applyAlone($both, $this->job($both))->assertForbidden();

        // A buyer-only account cannot apply at all; a guest is sent to sign in.
        $buyer = User::factory()->withRoles(Role::BUYER)->create();
        $this->applyAlone($buyer, $this->job($farmer))->assertForbidden();
        auth()->logout();
        $this->post(route('jobs.applications.store', $this->job($farmer)), $this->wage())->assertRedirect(route('login'));

        // A group bigger than the places left is refused when applying.
        $small = $this->job($farmer, ['required_workers' => 2]);
        [$leader, $a, $b] = [$this->worker(), $this->worker(), $this->worker()];
        $this->applyAsGroup($leader, $this->groupLedBy($leader, $a, $b), $small, [$a, $b])->assertSessionHasErrors('members');

        $this->assertSame(0, JobApplication::count());
    }

    public function test_the_job_page_shows_the_apply_form_to_workers_and_the_application_link_after_applying(): void
    {
        $job = $this->job($this->farmer());
        $worker = $this->worker();

        $this->actingAs($worker)->get(route('jobs.show', $job))->assertOk()->assertSee('Apply for this job');
        $this->applyAlone($worker, $job);
        $this->actingAs($worker)->get(route('jobs.show', $job))->assertOk()
            ->assertSee('You have applied for this job')->assertDontSee('Send application');
        auth()->logout();
        $this->get(route('jobs.show', $job))->assertOk()->assertSee('Sign in with an agricultural worker account');
    }

    public function test_my_applications_lists_my_own_and_group_applications_i_am_on_only(): void
    {
        $job = $this->job($this->farmer(), ['title' => 'Cut jute']);
        $other = $this->job($this->farmer(), ['title' => 'Plant rice']);
        [$leader, $member, $outsider] = [$this->worker(), $this->worker(), $this->worker()];
        $this->applyAsGroup($leader, $this->groupLedBy($leader, $member), $job, [$member]);
        $this->applyAlone($outsider, $other);

        $this->actingAs($member)->get(route('worker.applications.index'))->assertOk()->assertSee('Cut jute')->assertDontSee('Plant rice');
        $this->actingAs($outsider)->get(route('worker.applications.index'))->assertOk()->assertSee('Plant rice')->assertDontSee('Cut jute');
    }
}
