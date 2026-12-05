<?php

namespace App\Http\Controllers;

use App\Http\Requests\Cattle\UpdateParentsRequest;
use App\Models\Cattle;
use App\Services\LineageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F8: parentage and the family tree. Routes cattle.family-tree (GET) and cattle.parents.update (PUT),
 * routes/modules/cattle.php. Spec: docs/features/F8-parentage-and-family-tree.md.
 *
 * Coordinates only: who may see or change -> CattlePolicy (owner only, others 404), input -> UpdateParentsRequest,
 * the rules (herd, sex, birth order, no loops, lock and version) and every query -> LineageService.
 */
class LineageController extends Controller
{
    public function __construct(private readonly LineageService $lineage) {}

    /**
     * Parents, grandparents and great-grandparents, then the animal's own calves (?calves_page=N).
     * ?edit=parents opens the parent editor on the same page (active animals only). A GET never changes anything.
     */
    public function show(Request $request, Cattle $cattle): View
    {
        Gate::authorize('view', $cattle);

        $editing = $request->query('edit') === 'parents' && ! $cattle->isArchived();
        $tree = $this->lineage->ancestors($cattle);

        return view('cattle.family-tree', [
            'cattle' => $cattle,
            'generations' => collect($tree['positions'])->groupBy('generation'),
            'calves' => $this->lineage->calvesOf($cattle),
            'parents' => $this->lineage->parentsOf($cattle),
            'editing' => $editing,
            'candidates' => $editing ? [
                'mother' => $this->lineage->candidatesFor($cattle, 'mother'),
                'father' => $this->lineage->candidatesFor($cattle, 'father'),
            ] : null,
        ]);
    }

    /** Save both parent slots together. A stale page gets the usual 409 (CattleConflictException). */
    public function updateParents(UpdateParentsRequest $request, Cattle $cattle): RedirectResponse
    {
        [, $changed, $notes] = $this->lineage->updateParents(
            $request->user(), $cattle, $request->slot('mother'), $request->slot('father'), $request->version(),
        );

        return redirect()->route('cattle.family-tree', $cattle)
            ->with('status', $changed ? __('Parents saved.') : __('No changes: the parents were already recorded this way.'))
            ->with('lineage_notes', $notes);
    }
}
