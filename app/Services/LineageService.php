<?php

namespace App\Services;

use App\Exceptions\CattleConflictException;
use App\Models\Cattle;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * F8: parentage and family trees. Spec: docs/features/F8-parentage-and-family-tree.md §13–14.
 *
 * WRITES. updateParents() is the only code that sets mother_id / father_id. Every write that could break a
 * family link (this one, and F6 changes to sex or birth date via CattleService) first locks the OWNER's users
 * row: one farmer = one herd, so pedigree edits of the same farmer take turns, while different farmers never wait
 * for each other. Locking only the calf is not enough: two tabs could make A the mother of B and B the mother of
 * A at the same moment, each on a different row, and both would see a valid tree. With the owner lock the second
 * one sees the first link and is refused.
 *
 * READS. ancestors() walks up one generation at a time (one query per generation, never per animal) and keeps
 * every path, so an animal reached by two paths appears twice. F9 (inbreeding warnings) reuses it.
 */
class LineageService
{
    /** Generations shown on the family tree page and given to F9: parents, grandparents, great-grandparents. */
    public const MAX_DEPTH = 3;

    public const CALVES_PER_PAGE = 12;

    public const ACTIONS = ['keep', 'link', 'external', 'clear'];

    /** The parent each slot must be. */
    private const SLOT_SEX = ['mother' => 'female', 'father' => 'male'];

    /** Columns needed to draw a tree card or check a rule (no photo paths beyond what the card shows). */
    private const NODE_COLUMNS = ['id', 'farmer_id', 'public_id', 'nickname', 'farm_tag', 'sex', 'age_basis', 'birth_date',
        'estimated_age_months', 'age_recorded_on', 'mother_id', 'father_id', 'mother_details', 'father_details',
        'archived_at', 'photo_thumbnail_path', 'thumbnail_width', 'thumbnail_height', 'version'];

    /**
     * Save both parent slots of $child together, or neither.
     * Each slot command: ['action' => keep|link|external|clear, 'cattle_id' => ?int, 'kb_id' => ?string, 'details' => ?string].
     *
     * @return array{0: Cattle, 1: bool, 2: list<string>} the saved calf, whether anything changed, and notes for the farmer
     *
     * @throws ValidationException on a rule the farmer can fix (field keys "mother" / "father")
     * @throws CattleConflictException when the calf changed after the form was opened (409)
     */
    public function updateParents(User $actor, Cattle $child, array $mother, array $father, int $expectedVersion): array
    {
        return DB::transaction(function () use ($actor, $child, $mother, $father, $expectedVersion) {
            // 1. The owner lock is the FIRST database operation, so everything read below is current.
            $ownerId = $child->farmer_id;
            if ($actor->id !== $ownerId) {
                throw (new ModelNotFoundException)->setModel(Cattle::class, [$child->id]);
            }
            $this->lockHerd($ownerId);

            $locked = Cattle::query()->inHerdOf($ownerId)->whereKey($child->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $expectedVersion) {
                throw new CattleConflictException($locked);
            }
            if ($locked->isArchived()) {
                throw ValidationException::withMessages(['cattle' => __('This animal is archived. Restore it before making changes.')]);
            }

            // 2. Resolve both commands into the proposed pair, then check the pair.
            $errors = [];
            $notes = [];
            $proposed = [];
            foreach (['mother' => $mother, 'father' => $father] as $slot => $command) {
                try {
                    $proposed[$slot] = $this->resolve($locked, $slot, $command);
                } catch (ValidationException $e) {
                    $errors += $e->errors();
                }
            }

            if (! isset($errors['mother'], $errors['father']) && isset($proposed['mother'], $proposed['father'])) {
                [$m, $f] = [$proposed['mother']['id'], $proposed['father']['id']];
                if ($m !== null && $m === $f) {
                    $errors['father'] = [__('The same animal cannot be both the mother and the father.')];
                }
            }

            foreach ($proposed as $slot => $value) {
                if (isset($errors[$slot]) || ! $value['parent'] || ! $value['newLink']) {
                    continue;
                }
                $problem = $this->linkProblem($locked, $slot, $value['parent']);
                if ($problem !== null) {
                    $errors[$slot] = [$problem];

                    continue;
                }
                if ($locked->age_basis !== 'exact' || $value['parent']->age_basis !== 'exact') {
                    $notes[] = __(':slot: age order could not be verified, because one of the ages is estimated or not known.', ['slot' => $this->slotLabel($slot)]);
                }
            }

            // 3. No loops, checked through the WHOLE recorded ancestry (never only the 3 generations shown).
            $newParents = collect($proposed)->filter(fn ($value, $slot) => ! isset($errors[$slot]) && $value['parent'] && $value['newLink']);
            if ($newParents->isNotEmpty()) {
                $graph = $this->herdGraph($ownerId);
                foreach ($newParents as $slot => $value) {
                    $result = $this->reaches($graph, $value['parent']->id, $locked->id);
                    if ($result === 'cycle') {
                        $errors[$slot] = [__(':animal is already a descendant of this animal, so it cannot also be its parent.', ['animal' => $value['parent']->title()])];
                    } elseif ($result === 'corrupt') {
                        $errors[$slot] = [__('The recorded ancestry of :animal contains a loop or a missing record. Correct those parent links first.', ['animal' => $value['parent']->title()])];
                    }
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            // 4. Save both slots at once; the version goes up once, and only if something really changed.
            foreach ($proposed as $slot => $value) {
                $locked->{$slot.'_id'} = $value['id'];
                $locked->{$slot.'_details'} = $value['details'];
            }
            if (! $locked->isDirty(['mother_id', 'father_id', 'mother_details', 'father_details'])) {
                return [$locked, false, []];
            }
            $locked->version = $locked->version + 1;
            $locked->save();

            return [$locked, true, $notes];
        });
    }

    /**
     * F6 guard (spec §9): called by CattleService under the same herd lock before a profile change is saved.
     * A linked mother must stay female and a linked father male; a changed exact birth date must still come after
     * the linked parents' exact birth dates and before the linked calves' exact birth dates.
     *
     * @param  Cattle  $animal  the locked animal with the NEW values filled in, not yet saved
     */
    public function assertProfileChangeKeepsLinks(Cattle $animal): void
    {
        $sexChanged = $animal->isDirty('sex');
        $dateChanged = $animal->isDirty(['age_basis', 'birth_date']);
        if (! $sexChanged && ! $dateChanged) {
            return;
        }

        $calves = Cattle::query()->inHerdOf($animal->farmer_id)
            ->where(fn ($q) => $q->where('mother_id', $animal->id)->orWhere('father_id', $animal->id))
            ->sharedLock()->get(['id', 'mother_id', 'father_id', 'age_basis', 'birth_date']);

        if ($sexChanged) {
            if ($animal->sex !== 'female' && $calves->contains('mother_id', $animal->id)) {
                throw ValidationException::withMessages(['sex' => __('This animal is recorded as the mother of a calf, so it must stay female. Change that calf’s parents first.')]);
            }
            if ($animal->sex !== 'male' && $calves->contains('father_id', $animal->id)) {
                throw ValidationException::withMessages(['sex' => __('This animal is recorded as the father of a calf, so it must stay male. Change that calf’s parents first.')]);
            }
        }

        if ($dateChanged && $animal->age_basis === 'exact') {
            $born = $animal->birth_date->toDateString();
            $parents = Cattle::query()->inHerdOf($animal->farmer_id)
                ->whereIn('id', array_filter([$animal->mother_id, $animal->father_id]))
                ->sharedLock()->get(['id', 'age_basis', 'birth_date']);
            foreach ($parents as $parent) {
                if ($parent->age_basis === 'exact' && $parent->birth_date->toDateString() >= $born) {
                    throw ValidationException::withMessages(['birth_date' => __('This birth date is not after the birth date of a linked parent. Check the date, or change the parents first.')]);
                }
            }
            foreach ($calves as $calf) {
                if ($calf->age_basis === 'exact' && $calf->birth_date->toDateString() <= $born) {
                    throw ValidationException::withMessages(['birth_date' => __('This birth date is not before the birth date of a linked calf. Check the date, or change that calf’s parents first.')]);
                }
            }
        }
    }

    /**
     * The recorded ancestors of $root, up to $depth generations (1–3), one query per generation.
     * Each position: generation (1 = parents), path from the root (e.g. ['mother', 'father'] = mother's father),
     * side (the first step), state (linked | external | unknown | unavailable), cattle_id, cattle (for display)
     * and details (external text). External and unknown slots end their branch. A linked animal that is missing,
     * in another herd, or already on the same path (a loop in bad data) becomes "unavailable" and ends the branch.
     *
     * @return array{depth: int, positions: list<array{generation: int, path: list<string>, side: string, state: string, cattle_id: ?int, cattle: ?Cattle, details: ?string}>}
     */
    public function ancestors(Cattle $root, int $depth = self::MAX_DEPTH): array
    {
        $depth = max(1, min(self::MAX_DEPTH, $depth));
        $positions = [];
        // Each frontier item: the animal whose parents we look at next, its path, and the ids already on that path.
        $frontier = [['node' => $root, 'path' => [], 'seen' => [$root->id]]];

        for ($generation = 1; $generation <= $depth && $frontier !== []; $generation++) {
            $ids = collect($frontier)->flatMap(fn ($item) => [$item['node']->mother_id, $item['node']->father_id])->filter()->unique()->values();
            // One owner-scoped query for the whole generation, archived animals included.
            $found = $ids->isEmpty() ? collect() : Cattle::query()->inHerdOf($root->farmer_id)->whereIn('id', $ids)->get(self::NODE_COLUMNS)->keyBy('id');

            $next = [];
            foreach ($frontier as $item) {
                foreach (Cattle::PARENT_SLOTS as $slot) {
                    $path = [...$item['path'], $slot];
                    $position = ['generation' => $generation, 'path' => $path, 'side' => $path[0], 'state' => $item['node']->parentState($slot),
                        'cattle_id' => null, 'cattle' => null, 'details' => $item['node']->externalParentText($slot)];

                    if ($position['state'] === Cattle::PARENT_LINKED) {
                        $id = $item['node']->{$slot.'_id'};
                        $parent = $found->get($id);
                        if (! $parent || in_array($id, $item['seen'], true)) {
                            $position['state'] = 'unavailable'; // never reveal what a broken link points at
                            $position['details'] = null;
                        } else {
                            $position['cattle_id'] = $id;
                            $position['cattle'] = $parent;
                            $position['details'] = null;
                            $next[] = ['node' => $parent, 'path' => $path, 'seen' => [...$item['seen'], $id]];
                        }
                    }
                    $positions[] = $position;
                }
            }
            $frontier = $next;
        }

        return ['depth' => $depth, 'positions' => $positions];
    }

    /** The calf's linked parents, read with the owner condition. @return array{mother: ?Cattle, father: ?Cattle} */
    public function parentsOf(Cattle $cattle): array
    {
        $ids = array_filter([$cattle->mother_id, $cattle->father_id]);
        $found = $ids === [] ? collect() : Cattle::query()->inHerdOf($cattle->farmer_id)->whereIn('id', $ids)->get(self::NODE_COLUMNS)->keyBy('id');

        return ['mother' => $found->get($cattle->mother_id), 'father' => $found->get($cattle->father_id)];
    }

    /** Direct calves: newest registration first, 12 per page. The OR is grouped inside the owner condition. */
    public function calvesOf(Cattle $cattle, string $pageName = 'calves_page'): LengthAwarePaginator
    {
        return Cattle::query()->inHerdOf($cattle->farmer_id)
            ->where(fn ($q) => $q->where('mother_id', $cattle->id)->orWhere('father_id', $cattle->id))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::CALVES_PER_PAGE, self::NODE_COLUMNS, $pageName)
            ->withQueryString();
    }

    /**
     * The animals this farmer could choose for a slot: same herd (archived too), the right sex, not the calf itself.
     * Loops are not filtered out here; the save checks them on current data under the lock.
     */
    public function candidatesFor(Cattle $child, string $slot): Collection
    {
        return Cattle::query()->inHerdOf($child->farmer_id)
            ->where('sex', self::SLOT_SEX[$slot])
            ->whereKeyNot($child->id)
            ->orderByRaw('archived_at IS NOT NULL') // active animals first
            ->orderBy('farm_tag')
            ->orderBy('id')
            ->get(self::NODE_COLUMNS);
    }

    /** "Mother", "Father's mother", "Mother's mother's father", … (spec §8: read the path aloud). */
    public static function pathLabel(array $path): string
    {
        return match (implode('.', $path)) {
            'mother' => __('Mother'),
            'father' => __('Father'),
            'mother.mother' => __('Mother’s mother'),
            'mother.father' => __('Mother’s father'),
            'father.mother' => __('Father’s mother'),
            'father.father' => __('Father’s father'),
            'mother.mother.mother' => __('Mother’s mother’s mother'),
            'mother.mother.father' => __('Mother’s mother’s father'),
            'mother.father.mother' => __('Mother’s father’s mother'),
            'mother.father.father' => __('Mother’s father’s father'),
            'father.mother.mother' => __('Father’s mother’s mother'),
            'father.mother.father' => __('Father’s mother’s father'),
            'father.father.mother' => __('Father’s father’s mother'),
            'father.father.father' => __('Father’s father’s father'),
            default => implode(' › ', $path),
        };
    }

    /** The owner's users row as the herd's lock. Always taken before any cattle row (same order everywhere). */
    public function lockHerd(int $farmerId): void
    {
        User::query()->whereKey($farmerId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Turn one slot command into the proposed value for that slot.
     *
     * @return array{id: ?int, parent: ?Cattle, details: ?string, newLink: bool}
     */
    private function resolve(Cattle $child, string $slot, array $command): array
    {
        $currentId = $child->{$slot.'_id'};

        return match ($command['action'] ?? null) {
            // "Keep" stores exactly what is there now, even a link this check cannot read.
            'keep' => [
                'id' => $currentId,
                'parent' => $currentId ? Cattle::query()->inHerdOf($child->farmer_id)->whereKey($currentId)->first(self::NODE_COLUMNS) : null,
                'details' => $child->{$slot.'_details'},
                'newLink' => false,
            ],
            'clear' => ['id' => null, 'parent' => null, 'details' => null, 'newLink' => false],
            'external' => $this->resolveExternal($slot, $command),
            'link' => $this->resolveLink($child, $slot, $command),
            default => throw ValidationException::withMessages([$slot => __('Choose what to do with this parent.')]),
        };
    }

    private function resolveExternal(string $slot, array $command): array
    {
        $text = trim((string) ($command['details'] ?? ''));
        if ($text === '') {
            throw ValidationException::withMessages([$slot => __('Enter the :slot’s details, or choose another option.', ['slot' => mb_strtolower($this->slotLabel($slot))])]);
        }
        if (mb_strlen($text) > 300) {
            throw ValidationException::withMessages([$slot => __('The details can be at most 300 characters.')]);
        }

        return ['id' => null, 'parent' => null, 'details' => $text, 'newLink' => false];
    }

    /** Find the chosen animal IN THIS HERD by its number or its KB ID. Anything else gets one generic message. */
    private function resolveLink(Cattle $child, string $slot, array $command): array
    {
        $generic = __('Choose an available animal from your herd.');
        $id = $command['cattle_id'] ?? null;
        $kb = strtoupper(trim((string) ($command['kb_id'] ?? '')));
        $kb = preg_replace('/^KB-C-/', '', $kb);

        if ($id === null && $kb === '') {
            throw ValidationException::withMessages([$slot => __('Choose the :slot from your herd, or enter its KB ID.', ['slot' => mb_strtolower($this->slotLabel($slot))])]);
        }

        // Locking read: the newest committed sex and birth date, and nobody can change them until we commit.
        $query = Cattle::query()->inHerdOf($child->farmer_id)->lockForUpdate();
        $byId = $id !== null ? (clone $query)->whereKey($id)->first(self::NODE_COLUMNS) : null;
        $byKb = $kb !== '' ? (clone $query)->where('public_id', $kb)->first(self::NODE_COLUMNS) : null;

        if (($id !== null && ! $byId) || ($kb !== '' && ! $byKb)) {
            throw ValidationException::withMessages([$slot => $generic]);
        }
        if ($byId && $byKb && $byId->id !== $byKb->id) {
            throw ValidationException::withMessages([$slot => __('The animal chosen in the list and the KB ID you typed are different. Use only one of them.')]);
        }
        $parent = $byId ?? $byKb;

        return ['id' => $parent->id, 'parent' => $parent, 'details' => null, 'newLink' => $parent->id !== $child->{$slot.'_id'}];
    }

    /** Why $parent cannot be linked in $slot of $child, or null when it can (identity, sex, exact birth order). */
    private function linkProblem(Cattle $child, string $slot, Cattle $parent): ?string
    {
        if ($parent->id === $child->id) {
            return __('An animal cannot be its own parent.');
        }
        if ($parent->sex !== self::SLOT_SEX[$slot]) {
            return $slot === 'mother'
                ? __(':animal is not recorded as female. If you know it is female, correct its profile first.', ['animal' => $parent->title()])
                : __(':animal is not recorded as male. If you know it is male, correct its profile first.', ['animal' => $parent->title()]);
        }
        if ($child->age_basis === 'exact' && $parent->age_basis === 'exact'
            && $parent->birth_date->toDateString() >= $child->birth_date->toDateString()) {
            return __(':animal was not born before this animal (exact birth dates), so it cannot be its parent.', ['animal' => $parent->title()]);
        }

        return null;
    }

    /** id => [mother_id, father_id] for the whole herd: a small locking read of three columns. */
    private function herdGraph(int $farmerId): array
    {
        return Cattle::query()->inHerdOf($farmerId)->sharedLock()->get(['id', 'mother_id', 'father_id'])
            ->mapWithKeys(fn (Cattle $c) => [$c->id => [$c->mother_id, $c->father_id]])->all();
    }

    /**
     * Walk up from $start through every recorded ancestor (iterative depth-first search, no depth limit).
     * Returns "cycle" if $target is among them, "corrupt" if the ancestry already contains a loop or a link to an
     * animal outside the herd, otherwise "ok". A shared ancestor reached by two paths is fine (checked once).
     */
    private function reaches(array $graph, int $start, int $target): string
    {
        $done = [];    // fully checked: everything above is fine
        $onPath = [];  // on the path we are walking now: meeting one again means a loop
        $stack = [[$start, false]];

        while ($stack !== []) {
            [$node, $leaving] = array_pop($stack);
            if ($leaving) {
                unset($onPath[$node]);
                $done[$node] = true;

                continue;
            }
            if ($node === $target) {
                return 'cycle';
            }
            if (isset($done[$node])) {
                continue;
            }
            if (isset($onPath[$node]) || ! isset($graph[$node])) {
                return 'corrupt';
            }
            $onPath[$node] = true;
            $stack[] = [$node, true];
            foreach ($graph[$node] as $parent) {
                if ($parent !== null) {
                    $stack[] = [$parent, false];
                }
            }
        }

        return 'ok';
    }

    private function slotLabel(string $slot): string
    {
        return $slot === 'mother' ? __('Mother') : __('Father');
    }
}
