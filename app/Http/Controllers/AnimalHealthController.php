<?php

namespace App\Http\Controllers;

use App\Models\AnimalHealthRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F17: animal health guidance. Routes: routes/modules/health.php (guidance.animal-health.*).
 *
 * Coordinates only: who may act -> AnimalHealthRecordPolicy. Submitting (store), the urgency rules, the AI call,
 * the photo and retry are added in later tasks; until then guidance.animal-health.store stays on PlannedController (501).
 */
class AnimalHealthController extends Controller
{
    /** "My animal health checks": this farmer's own assessments, newest first. */
    public function index(Request $request): View
    {
        Gate::authorize('create', AnimalHealthRecord::class); // the workspace needs the Farmer role

        $records = AnimalHealthRecord::query()
            ->where('farmer_id', $request->user()->id) // never from the request: always the signed-in account
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(AnimalHealthRecord::PER_PAGE);

        return view('guidance.animal-health.index', ['records' => $records]);
    }

    public function create(): View
    {
        Gate::authorize('create', AnimalHealthRecord::class);

        return view('guidance.animal-health.create');
    }

    public function show(AnimalHealthRecord $record): View
    {
        Gate::authorize('view', $record);

        return view('guidance.animal-health.show', ['record' => $record]);
    }
}
