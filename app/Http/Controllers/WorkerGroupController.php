<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkerBooking\InviteGroupMemberRequest;
use App\Http\Requests\WorkerBooking\SaveWorkerGroupRequest;
use App\Models\WorkerGroup;
use App\Models\WorkerGroupMember;
use App\Services\WorkerGroupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F21: worker groups led by a group leader. Routes: routes/modules/jobs.php (IA.md §5.7).
 * Groups are created, renamed and deleted by their leader. Members join only by accepting an invitation.
 */
class WorkerGroupController extends Controller
{
    public function __construct(private readonly WorkerGroupService $groups) {}

    /** Groups I lead, groups I am in, and invitations waiting for my answer (worker.groups.index). */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', WorkerGroup::class);
        $user = $request->user();

        $memberships = WorkerGroupMember::query()->where('worker_id', $user->id)
            ->with('group.leader')->orderBy('id')->get();

        return view('worker-booking.groups.index', [
            'led' => WorkerGroup::query()->where('leader_id', $user->id)->withCount('activeMemberships')->orderBy('name')->get(),
            'joined' => $memberships->where('status', WorkerGroupMember::STATUS_ACTIVE),
            'invitations' => $memberships->where('status', WorkerGroupMember::STATUS_INVITED),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', WorkerGroup::class);

        return view('worker-booking.groups.create');
    }

    /** The leader is always the signed-in worker, never a form field (worker.groups.store). */
    public function store(SaveWorkerGroupRequest $request): RedirectResponse
    {
        $group = new WorkerGroup($request->validated());
        $group->leader_id = $request->user()->id;
        $group->save();

        return redirect()->route('worker.groups.show', $group)
            ->with('status', __('Group created. Invite workers by their mobile number; they must accept before they can be on a roster.'));
    }

    /** Members and invitations. The leader sees the invite form; others see Accept, Decline or Leave. */
    public function show(Request $request, WorkerGroup $group): View
    {
        Gate::authorize('view', $group);
        $group->load(['leader', 'memberships.worker']);

        return view('worker-booking.groups.show', [
            'group' => $group,
            'isLeader' => $group->isLedBy($request->user()),
            'myMembership' => $group->membershipOf($request->user()),
        ]);
    }

    public function edit(WorkerGroup $group): View
    {
        Gate::authorize('update', $group);

        return view('worker-booking.groups.edit', ['group' => $group]);
    }

    public function update(SaveWorkerGroupRequest $request, WorkerGroup $group): RedirectResponse
    {
        $group->update($request->validated());

        return redirect()->route('worker.groups.show', $group)->with('status', __('Group renamed.'));
    }

    /** Applications already sent keep their own roster copy and the group's name (worker.groups.destroy). */
    public function destroy(WorkerGroup $group): RedirectResponse
    {
        Gate::authorize('delete', $group);
        $group->delete();

        return redirect()->route('worker.groups.index')->with('status', __('Group deleted. Applications already sent are not changed.'));
    }

    /** The leader invites a worker by mobile number (worker.groups.members.store). */
    public function invite(InviteGroupMemberRequest $request, WorkerGroup $group): RedirectResponse
    {
        $member = $this->groups->invite($group, $request->validated('phone'));

        return redirect()->route('worker.groups.show', $group)
            ->with('status', __(':name is invited. They will be a member after they accept.', ['name' => $member->worker->name]));
    }

    /** The invited worker accepts (worker.groups.membership.update). Only their own invitation, found by the login. */
    public function accept(Request $request, WorkerGroup $group): RedirectResponse
    {
        $membership = $group->membershipOf($request->user()) ?? abort(404);
        $this->groups->accept($membership);

        return redirect()->route('worker.groups.show', $group)->with('status', __('You joined :group.', ['group' => $group->name]));
    }

    /** Decline, leave, or (leader) remove a member (worker.groups.members.destroy). The route makes sure $membership is in $group. */
    public function removeMember(Request $request, WorkerGroup $group, WorkerGroupMember $membership): RedirectResponse
    {
        Gate::authorize('removeMember', [$group, $membership]);
        $leaving = $membership->worker_id === $request->user()->id;
        $this->groups->remove($membership);

        return $leaving
            ? redirect()->route('worker.groups.index')->with('status', __('You are no longer in :group.', ['group' => $group->name]))
            : redirect()->route('worker.groups.show', $group)->with('status', __('Member removed. Applications already sent are not changed.'));
    }
}
