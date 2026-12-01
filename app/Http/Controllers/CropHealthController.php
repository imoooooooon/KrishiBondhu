<?php

namespace App\Http\Controllers;

use App\Http\Requests\CropHealth\StoreCropHealthRequest;
use App\Models\CropHealthRecord;
use App\Services\CropHealthService;
use App\Services\CropListingPhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * F16: crop disease identification. Routes: routes/modules/health.php (guidance.crop-health.*).
 *
 * Coordinates only: who may act -> CropHealthRecordPolicy, valid input -> StoreCropHealthRequest,
 * saving and the AI call -> CropHealthService. Nothing about Gemini is in this class.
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

    /** Try a failed check again with the SAME saved answers and photo. POST only: it calls the AI service. */
    public function retry(CropHealthRecord $record): RedirectResponse
    {
        Gate::authorize('retry', $record);

        $back = redirect()->route('guidance.crop-health.show', $record);

        if (! $record->canRetry()) {
            return $back->withErrors(['retry' => __('This request cannot be tried again. Make a new request instead.')]);
        }

        if (($wait = $record->retryWaitSeconds()) > 0) {
            return $back->withErrors(['retry' => trans_choice('Please wait :count second before trying again.|Please wait :count seconds before trying again.', $wait, ['count' => $wait])]);
        }

        // process() claims the record first; if another request claimed it a moment ago, nothing is sent twice.
        $this->assessments->process($record);

        return $back;
    }

    /**
     * Start an F19 treatment record from this check: open the existing treatment form with the problem filled in.
     * The record is looked up and checked here on the server, so a farmer cannot fill the form from someone else's
     * check. Nothing is saved: the farmer writes what was actually done and presses Save on the F19 form.
     */
    public function treatment(CropHealthRecord $record): RedirectResponse
    {
        Gate::authorize('view', $record);

        return redirect()->route('treatments.create')->withInput($record->treatmentDraft());
    }

    /** The private crop photo: only its owner gets it, checked on every request. */
    public function photo(CropHealthRecord $record, CropListingPhotoService $photos): Response
    {
        Gate::authorize('view', $record);

        $bytes = $photos->read($record->photo_path);
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Length' => (string) strlen($bytes),
        ]);
    }
}
