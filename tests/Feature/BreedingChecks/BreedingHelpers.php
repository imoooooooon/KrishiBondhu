<?php

namespace Tests\Feature\BreedingChecks;

use App\Models\Cattle;
use App\Models\Role;
use App\Models\User;
use App\Services\BreedingCheckService;

/**
 * Pedigree fixtures for the F9 tests. Links are written directly (like F8's own test setup), on animals of unknown age,
 * so any family shape can be built. The app itself writes links only through LineageService.
 */
trait BreedingHelpers
{
    protected function farmer(): User
    {
        return User::factory()->withRoles(Role::FARMER)->create();
    }

    protected function cow(User $farmer, array $overrides = []): Cattle
    {
        return Cattle::factory()->for($farmer, 'farmer')->unknownAge()->create(['sex' => 'female'] + $overrides)->fresh();
    }

    protected function bull(User $farmer, array $overrides = []): Cattle
    {
        return Cattle::factory()->for($farmer, 'farmer')->unknownAge()->create(['sex' => 'male'] + $overrides)->fresh();
    }

    /** Link parents (null = leave the slot as it is). */
    protected function link(Cattle $child, ?Cattle $mother = null, ?Cattle $father = null): Cattle
    {
        $child->forceFill(array_filter(['mother_id' => $mother?->id, 'father_id' => $father?->id]))->save();

        return $child->fresh();
    }

    /** Give $root a complete, fresh family down to $depth generations (2 + 4 + 8 new animals for depth 3). */
    protected function fullFamily(Cattle $root, int $depth = 3): Cattle
    {
        if ($depth === 0) {
            return $root;
        }
        $mother = $this->fullFamily($this->cow($root->farmer), $depth - 1);
        $father = $this->fullFamily($this->bull($root->farmer), $depth - 1);

        return $this->link($root, $mother, $father);
    }

    /** The animal at a path below $root, e.g. ['mother', 'father']. */
    protected function at(Cattle $root, array $path): Cattle
    {
        $node = $root;
        foreach ($path as $slot) {
            $node = Cattle::findOrFail($node->{$slot.'_id'});
        }

        return $node;
    }

    protected function check(Cattle $cow, Cattle|string $sire): array
    {
        return app(BreedingCheckService::class)->assess($cow->fresh(), $sire instanceof Cattle ? $sire->fresh() : $sire);
    }

    /** @return list<string> the gap paths as "mother.father" strings */
    protected function gapPaths(array $gaps): array
    {
        return array_map(fn ($g) => implode('.', $g['path']), $gaps);
    }
}
