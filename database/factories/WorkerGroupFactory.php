<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use App\Models\WorkerGroup;
use App\Models\WorkerGroupMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test worker groups (F21). The leader is a new worker unless one is given.
 * Example: WorkerGroup::factory()->for($leader, 'leader')->withActiveMembers($a, $b)->create();
 *
 * @extends Factory<WorkerGroup>
 */
class WorkerGroupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'leader_id' => User::factory()->withRoles(Role::WORKER),
            'name' => fake()->unique()->words(2, true).' team',
        ];
    }

    /** Members who already accepted their invitation. */
    public function withActiveMembers(User ...$workers): static
    {
        return $this->afterCreating(function (WorkerGroup $group) use ($workers) {
            foreach ($workers as $worker) {
                $member = new WorkerGroupMember;
                $member->forceFill([
                    'worker_group_id' => $group->id,
                    'worker_id' => $worker->id,
                    'status' => WorkerGroupMember::STATUS_ACTIVE,
                    'joined_at' => now(),
                ])->save();
            }
        });
    }
}
