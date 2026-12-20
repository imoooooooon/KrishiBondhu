<?php

namespace App\Http\Controllers;

use App\Models\Cattle;
use App\Models\CattleAgentPermission;
use App\Models\InseminationRecord;
use App\Models\Role;
use App\Models\User;
use App\Policies\CattleAgentPermissionPolicy;
use App\Services\CattleAgentPermissionService;
use App\Services\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** F7 permission UI and read-only service history. Writes use the existing T1 service. */
class CattleAgentAccessController extends Controller
{
    public function __construct(
        private readonly CattleAgentPermissionService $permissions,
        private readonly CattleAgentPermissionPolicy $policy,
    ) {}

    public function history(Request $request, Cattle $cattle): View
    {
        $actor = $request->user();
        $this->policy->viewRecords($actor, $cattle)->authorize();
        $owner = Gate::forUser($actor)->allows('view', $cattle);
        $shares = $owner ? CattleAgentPermission::query()->where('cattle_id', $cattle->id)
            ->active()->with('agent')->orderBy('id')->get() : collect();
        $records = InseminationRecord::query()->where('cattle_id', $cattle->id)
            ->when(! $owner, fn ($query) => $query->where('agent_id', $actor->id))
            ->orderByDesc('service_date')->orderByDesc('id')->paginate(12);

        return view('insemination.history', [
            'cattle' => $cattle,
            'owner' => $owner,
            'shares' => $shares,
            'records' => $records,
        ]);
    }

    public function store(Request $request, Cattle $cattle): RedirectResponse
    {
        Gate::authorize('update', $cattle);
        $data = $request->validate(['agent_phone' => ['required', 'string', 'max:40']]);
        $phone = PhoneNumber::normalize($data['agent_phone']);
        if (! PhoneNumber::isValid($phone)) {
            throw ValidationException::withMessages(['agent_phone' => __('f7.invalid_phone')]);
        }
        $agent = User::query()->where('phone', $phone)->whereHas('roles', fn ($query) => $query->where('slug', Role::INSEMINATION_AGENT))->first();
        if ($agent === null || $agent->id === $request->user()->id) {
            throw ValidationException::withMessages(['agent_phone' => __('f7.invalid_agent')]);
        }
        $this->permissions->grant($request->user(), $cattle, $agent);

        return redirect()->route('cattle.inseminations.index', $cattle)->with('status', __('f7.granted'));
    }

    public function destroy(Request $request, Cattle $cattle, User $agent): RedirectResponse
    {
        Gate::authorize('update', $cattle);
        $this->permissions->revoke($request->user(), $cattle, $agent);

        return redirect()->route('cattle.inseminations.index', $cattle)->with('status', __('f7.revoked'));
    }

    public function agentHistory(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor->hasRole(Role::INSEMINATION_AGENT), 403);

        $sharedCattle = CattleAgentPermission::query()->where('agent_id', $actor->id)
            ->active()->select('cattle_id');
        $records = InseminationRecord::query()->where('agent_id', $actor->id)
            ->whereIn('cattle_id', $sharedCattle)->with('cattle')
            ->orderByDesc('service_date')->orderByDesc('id')->paginate(12);

        return view('insemination.agent-history', ['records' => $records]);
    }

    public function workspace(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor->hasRole(Role::INSEMINATION_AGENT), 403);
        $shares = CattleAgentPermission::query()->where('agent_id', $actor->id)->active()
            ->with('cattle')->orderByDesc('granted_at')->orderByDesc('id')->paginate(12);

        return view('insemination.workspace', ['shares' => $shares]);
    }
}
