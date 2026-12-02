<?php

namespace Tests\Feature\Lineage;

use App\Models\Cattle;
use App\Models\Role;
use App\Models\User;
use App\Services\CattleAge;
use Illuminate\Support\Carbon;

/** Shared test data for the F8 tests: herds, animals with known sex and age, and parent forms. */
trait LineageHelpers
{
    protected function farmer(): User
    {
        return User::factory()->withRoles(Role::FARMER)->create();
    }

    protected function day(int $offset): string
    {
        return Carbon::parse(CattleAge::today())->addDays($offset)->toDateString();
    }

    /** An animal of $farmer. Default: female, born exactly 3 years ago. */
    protected function animal(User $farmer, array $overrides = []): Cattle
    {
        return Cattle::factory()->for($farmer, 'farmer')->create($overrides)->fresh();
    }

    protected function cow(User $farmer, int $daysOld, array $overrides = []): Cattle
    {
        return $this->animal($farmer, ['sex' => 'female', 'birth_date' => $this->day(-$daysOld)] + $overrides);
    }

    protected function bull(User $farmer, int $daysOld, array $overrides = []): Cattle
    {
        return $this->animal($farmer, ['sex' => 'male', 'birth_date' => $this->day(-$daysOld)] + $overrides);
    }

    /** Set links directly in the database (test setup only; the app writes them through LineageService). */
    protected function setParents(Cattle $child, ?Cattle $mother, ?Cattle $father = null): Cattle
    {
        $child->forceFill(['mother_id' => $mother?->id, 'father_id' => $father?->id])->save();

        return $child->fresh();
    }

    /**
     * The parent editor form. Each slot: 'keep' | ['link', id] | ['kb', 'KB-C-…'] | ['external', 'text'] | 'clear'.
     *
     * @return array<string, mixed>
     */
    protected function parentForm(Cattle $child, mixed $mother = 'keep', mixed $father = 'keep'): array
    {
        $form = ['version' => $child->fresh()->version];
        foreach (['mother' => $mother, 'father' => $father] as $slot => $command) {
            [$action, $value] = is_array($command) ? $command : [$command, null];
            $form[$slot.'_action'] = $action === 'kb' ? 'link' : $action;
            match ($action) {
                'link' => $form[$slot.'_id'] = $value,
                'kb' => $form[$slot.'_kb_id'] = $value,
                'external' => $form[$slot.'_details'] = $value,
                default => null,
            };
        }

        return $form;
    }

    protected function putParents(User $actor, Cattle $child, mixed $mother = 'keep', mixed $father = 'keep')
    {
        return $this->actingAs($actor)->from(route('cattle.family-tree', [$child, 'edit' => 'parents']))
            ->put(route('cattle.parents.update', $child), $this->parentForm($child, $mother, $father));
    }
}
