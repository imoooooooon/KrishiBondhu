<?php

namespace App\Http\Controllers;

use App\Models\CropHealthRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F16: crop disease identification. Routes: routes/modules/health.php (guidance.crop-health.*).
 *
 * Coordinates only: who may act -> CropHealthRecordPolicy. Submitting (store), the AI call, the photo and retry
 * are added in later tasks; until then guidance.crop-health.store stays on PlannedController (501).
 */
class CropHealthController extends Controller
{
    /** "My crop health checks": this farmer's own assessments, newest first. */
    public function index(Request $request): View
    {
        Gate::authorize('create', CropHealthRecord::class); // the workspace needs the Farmer role

        $records = CropHealthRecord::query()
            ->where('farmer_id', $request->user()->id) // never from the request: always the signed-in account
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(CropHealthRecord::PER_PAGE);

        return view('guidance.crop-health.index', ['records' => $records]);
    }

    public function create(): View
    {
        Gate::authorize('create', CropHealthRecord::class);

        return view('guidance.crop-health.create');
    }

    public function show(CropHealthRecord $record): View
    {
        Gate::authorize('view', $record);

        return view('guidance.crop-health.show', ['record' => $record]);
    }
}
