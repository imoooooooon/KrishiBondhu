<?php

namespace App\Http\Controllers;

use App\Http\Requests\CropHealth\StoreCropHealthRequest;
use App\Models\CropHealthRecord;
use App\Services\CropHealthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * F16: crop disease identification. Routes: routes/modules/health.php (guidance.crop-health.*).
 *
 * Coordinates only: who may act -> CropHealthRecordPolicy, valid input -> StoreCropHealthRequest,
 * saving -> CropHealthService. The AI call, the photo page and retry are added in later tasks.
 */
class CropHealthController extends Controller
{
    public function __construct(private readonly CropHealthService $assessments) {}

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

        // Made by the server for each new form; sending the same form twice then saves only one assessment.
        // After a validation error the same token is kept, unless it was malformed: then a fresh one, or the form could never be sent.
        $previous = old('submission_token');

        return view('guidance.crop-health.create', ['submissionToken' => Str::isUuid($previous) ? $previous : (string) Str::uuid()]);
    }

    /**
     * Save the farmer's input and photo, then ask the AI service straight away (bounded by a time limit).
     * A repeated form (same token) is not processed again. Whatever happens, the farmer lands on the result page.
     */
    public function store(StoreCropHealthRequest $request): RedirectResponse
    {
        [$record, $created] = $this->assessments->createRecord(
            $request->user(),
            $request->assessmentFields(),
            $request->validated('submission_token'),
            $request->file('photo'),
            app()->getLocale(),
        );

        if ($created) {
            $this->assessments->process($record);
        }

        return redirect()->route('guidance.crop-health.show', $record);
    }

    public function show(CropHealthRecord $record): View
    {
        Gate::authorize('view', $record);

        return view('guidance.crop-health.show', ['record' => $record]);
    }
}
