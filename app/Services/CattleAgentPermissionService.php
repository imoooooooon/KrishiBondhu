<?php

namespace App\Services;

use App\Models\Cattle;
use App\Models\CattleAgentPermission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** F7: permissions are cow-specific; they never grant access to the whole F6 herd. */
class CattleAgentPermissionService
{
    public function __construct(private readonly LineageService $lineage) {}

    public function grant(User $farmer, Cattle $cow, User $agent): CattleAgentPermission
    {
        return DB::transaction(function () use ($farmer, $cow, $agent) {
            $cow = $this->lockOwnedCow($farmer, $cow);
            if ($cow->isArchived() || $cow->sex !== 'female') {
                throw ValidationException::withMessages(['cattle' => __('Choose one of your active cows.')]);
            }
            if ($agent->id === $farmer->id || ! $agent->fresh()->hasRole(Role::INSEMINATION_AGENT)) {
                throw ValidationException::withMessages(['agent' => __('Choose an insemination agent other than yourself.')]);
            }

            $permission = CattleAgentPermission::query()->where('cattle_id', $cow->id)
                ->where('agent_id', $agent->id)->first();
            if ($permission && $permission->revoked_at === null) {
                return $permission;
            }

            $permission ??= new CattleAgentPermission;
            $permission->forceFill(['cattle_id' => $cow->id, 'agent_id' => $agent->id,
                'granted_at' => now(), 'revoked_at' => null])->save();

            return $permission;
        });
    }

    public function revoke(User $farmer, Cattle $cow, User $agent): void
    {
        DB::transaction(function () use ($farmer, $cow, $agent) {
            $cow = $this->lockOwnedCow($farmer, $cow);
            CattleAgentPermission::query()->where('cattle_id', $cow->id)
                ->where('agent_id', $agent->id)->active()->update(['revoked_at' => now()]);
        });
    }

    /** Read permission is distinct from write eligibility. Archived cows may retain readable history. */
    public function isSharedWith(User $agent, Cattle $cow): bool
    {
        return $agent->fresh()->hasRole(Role::INSEMINATION_AGENT)
            && CattleAgentPermission::query()->where('cattle_id', $cow->id)
                ->where('agent_id', $agent->id)->active()->exists();
    }

    /** Future F7 record writes must acquire this same herd lock before rechecking the share. */
    private function lockOwnedCow(User $farmer, Cattle $cow): Cattle
    {
        Gate::forUser($farmer->fresh())->authorize('update', $cow);
        $this->lineage->lockHerd($cow->farmer_id);
        $locked = Cattle::query()->whereKey($cow->id)->lockForUpdate()->firstOrFail();
        Gate::forUser($farmer->fresh())->authorize('update', $locked);

        return $locked;
    }
}
