<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\Role;
use App\Models\User;
use App\Models\WorkerGroup;
use App\Models\WorkerGroupMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F21: worker groups. A leader invites; a worker is a member only after accepting. */
class WorkerGroupTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    public function test_a_worker_creates_a_group_and_becomes_its_leader(): void
    {
        $leader = $this->worker();
        $impostor = $this->worker();

        $this->actingAs($leader)->post(route('worker.groups.store'), ['name' => 'Rahim team', 'leader_id' => $impostor->id])
            ->assertRedirect();

        $group = WorkerGroup::sole();
        $this->assertSame([$leader->id, 'Rahim team'], [$group->leader_id, $group->name]); // leader_id from the form is ignored
        $this->actingAs($leader)->post(route('worker.groups.store'), ['name' => 'Rahim team'])->assertSessionHasErrors('name');
    }

    public function test_only_agricultural_workers_can_have_groups(): void
    {
        $farmer = $this->farmer();

        $this->actingAs($farmer)->get(route('worker.groups.index'))->assertForbidden();
        $this->actingAs($farmer)->post(route('worker.groups.store'), ['name' => 'X'])->assertForbidden();
        $this->assertSame(0, WorkerGroup::count());
    }

    public function test_an_invited_worker_must_accept_before_being_a_member(): void
    {
        $leader = $this->worker();
        $worker = $this->worker('Salma');
        $group = $this->groupLedBy($leader);

        // Typed with the country code and spaces: still found.
        $this->actingAs($leader)->post(route('worker.groups.members.store', $group), ['phone' => '+88 '.$worker->phone])
            ->assertSessionHasNoErrors();
        $membership = WorkerGroupMember::sole();
        $this->assertSame(WorkerGroupMember::STATUS_INVITED, $membership->status);
        $this->assertSame(0, $group->activeMemberships()->count());

        $this->actingAs($worker)->get(route('worker.groups.index'))->assertOk()->assertSee('Waiting for your answer');
        $this->actingAs($worker)->patch(route('worker.groups.membership.update', $group))->assertRedirect(route('worker.groups.show', $group));

        $this->assertSame(WorkerGroupMember::STATUS_ACTIVE, $membership->fresh()->status);
        $this->assertNotNull($membership->fresh()->joined_at);
    }

    public function test_invitations_need_a_registered_worker_who_is_not_already_in_the_group(): void
    {
        $leader = $this->worker();
        $group = $this->groupLedBy($leader);
        $buyer = User::factory()->withRoles(Role::BUYER)->create();
        $worker = $this->worker();

        $this->actingAs($leader)->post(route('worker.groups.members.store', $group), ['phone' => '01999999999'])->assertSessionHasErrors('phone');
        $this->actingAs($leader)->post(route('worker.groups.members.store', $group), ['phone' => $buyer->phone])->assertSessionHasErrors('phone');
        $this->actingAs($leader)->post(route('worker.groups.members.store', $group), ['phone' => $leader->phone])->assertSessionHasErrors('phone');
        $this->actingAs($leader)->post(route('worker.groups.members.store', $group), ['phone' => $worker->phone])->assertSessionHasNoErrors();
        $this->actingAs($leader)->post(route('worker.groups.members.store', $group), ['phone' => $worker->phone])->assertSessionHasErrors('phone');

        $this->assertSame(1, WorkerGroupMember::count());
    }

    public function test_only_the_leader_invites_renames_removes_and_deletes(): void
    {
        $leader = $this->worker();
        [$member, $other, $stranger] = [$this->worker(), $this->worker(), $this->worker()];
        $group = $this->groupLedBy($leader, $member, $other);
        $otherMembership = $group->membershipOf($other);

        $this->actingAs($member)->post(route('worker.groups.members.store', $group), ['phone' => $stranger->phone])->assertForbidden();
        $this->actingAs($member)->put(route('worker.groups.update', $group), ['name' => 'Mine now'])->assertForbidden();
        $this->actingAs($member)->delete(route('worker.groups.members.destroy', [$group, $otherMembership]))->assertNotFound();
        $this->actingAs($member)->delete(route('worker.groups.destroy', $group))->assertForbidden();
        $this->actingAs($stranger)->get(route('worker.groups.show', $group))->assertNotFound();
        $this->actingAs($stranger)->post(route('worker.groups.members.store', $group), ['phone' => $stranger->phone])->assertNotFound();
        // A stranger cannot "accept" an invitation they never got.
        $this->actingAs($stranger)->patch(route('worker.groups.membership.update', $group))->assertNotFound();

        $this->assertSame(2, $group->activeMemberships()->count());
        $this->assertNotSame('Mine now', $group->fresh()->name);

        $this->actingAs($leader)->delete(route('worker.groups.members.destroy', [$group, $otherMembership]))->assertSessionHasNoErrors();
        $this->assertSame(1, $group->activeMemberships()->count());
    }

    public function test_a_membership_of_another_group_cannot_be_removed_through_this_group(): void
    {
        $leader = $this->worker();
        $group = $this->groupLedBy($leader);
        $foreign = $this->groupLedBy($this->worker(), $this->worker());

        $this->actingAs($leader)->delete(route('worker.groups.members.destroy', [$group, $foreign->memberships()->first()]))->assertNotFound();
        $this->assertSame(1, $foreign->memberships()->count());
    }

    public function test_a_member_can_leave_and_deleting_a_group_keeps_applications_already_sent(): void
    {
        $farmer = $this->farmer();
        $leader = $this->worker();
        [$a, $b] = [$this->worker(), $this->worker()];
        $group = $this->groupLedBy($leader, $a, $b);
        $this->applyAsGroup($leader, $group, $this->job($farmer), [$a, $b]);
        $application = $this->latestApplication();

        $this->actingAs($a)->delete(route('worker.groups.members.destroy', [$group, $group->membershipOf($a)]))
            ->assertRedirect(route('worker.groups.index'));
        $this->assertNull($group->membershipOf($a));

        $name = $group->name;
        $this->actingAs($leader)->delete(route('worker.groups.destroy', $group))->assertRedirect(route('worker.groups.index'));

        $fresh = $application->fresh();
        $this->assertNull($fresh->worker_group_id);
        $this->assertSame([$name, 3, 3], [$fresh->group_name, $fresh->headcount, $fresh->workers()->count()]);
    }
}
