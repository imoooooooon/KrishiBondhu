<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnimalHealth\StoreAnimalHealthRequest;
use App\Models\AnimalHealthRecord;
use App\Services\AnimalHealthService;
use App\Services\AnimalHealthUrgencyService;
use App\Services\CropListingPhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * F17: animal health guidance. Routes: routes/modules/health.php (guidance.animal-health.*).
 *
 * Coordinates only: who may act -> AnimalHealthRecordPolicy, valid input -> StoreAnimalHealthRequest,
 * urgency -> AnimalHealthUrgencyService, saving and the AI call -> AnimalHealthService.
 */
class AnimalHealthController extends Controller
{
    public function __construct(
        private readonly AnimalHealthService $assessments,
        private readonly AnimalHealthUrgencyService $urgency,
    ) {}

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

        // Made by the server for each new form; sending the same form twice then saves only one assessment.
        // After a validation error the same token is kept, unless it was malformed: then a fresh one, or the form could never be sent.
        $previous = old('submission_token');

        return view('guidance.animal-health.create', ['submissionToken' => Str::isUuid($previous) ? $previous : (string) Str::uuid()]);
    }

    /**
     * Validate, work out the urgency on the server (never from the form), save, then:
     *  - emergency: no AI at all; straight to the result page with the "contact a vet now" warning;
     *  - otherwise: ask the AI once (bounded by a time limit), then show the result page.
     * A repeated form (same token) is not processed again.
     */
    public function store(StoreAnimalHealthRequest $request): RedirectResponse
    {
        $fields = $request->assessmentFields();
        $assessment = $this->urgency->assess($fields['symptoms'], $fields['age_group']);

        [$record, $created] = $this->assessments->createRecord(
            $request->user(),
            $fields,
            $request->validated('submission_token'),
            $request->file('photo'),
            app()->getLocale(),
            $assessment['urgency'],
            $assessment['reasons'],
        );

        if ($created && ! $record->isSkipped()) {
            $this->assessments->process($record);
        }

        $redirect = redirect()->route('guidance.animal-health.show', $record);

        // The same form sent again keeps the ORIGINAL record untouched and makes no AI call. But if the NEW answers
        // contain an emergency sign and the saved record does not already say so, the farmer must still be warned now:
        // a one-time notice (flashed, never saved) with the new reasons and the vet link.
        if (! $created && $assessment['urgency'] === AnimalHealthRecord::URGENCY_EMERGENCY && ! $record->isEmergency()) {
            // Tied to THIS record's id, so it can never show on another check's page.
            $redirect->with('emergency_notice', ['record_id' => $record->id, 'reasons' => $assessment['reasons'], 'species' => $fields['species']]);
        }

        return $redirect;
    }

    public function show(AnimalHealthRecord $record): View
    {
        Gate::authorize('view', $record);

        return view('guidance.animal-health.show', ['record' => $record]);
    }

    /**
     * Try a failed check again with the SAME saved answers and photo. POST only: it calls the AI service.
     * The record decides whether that is allowed (retryRefusal); the atomic claim inside process() still guards against
     * two requests at once, so no attempt is used twice. The urgency and the farmer's answers are never touched.
     */
    public function retry(AnimalHealthRecord $record): RedirectResponse
    {
        Gate::authorize('retry', $record);

        $back = redirect()->route('guidance.animal-health.show', $record);

        if ($refusal = $record->retryRefusal()) {
            return $back->withErrors(['retry' => $refusal]);
        }

        $this->assessments->process($record);

        return $back;
    }

    /**
     * "Start a treatment record": opens the existing F19 form with the farmer's own words filled in. POST only (it is an
     * action, and keeps the description out of the URL). Saves nothing: the farmer reviews and submits that form.
     */
    public function treatment(AnimalHealthRecord $record): RedirectResponse
    {
        Gate::authorize('view', $record);

        return redirect()->route('treatments.create')->withInput($record->treatmentDraft());
    }

    /** The private animal photo: only its owner gets it, checked on every request. */
    public function photo(AnimalHealthRecord $record, CropListingPhotoService $photos): Response
    {
        Gate::authorize('view', $record);

        $bytes = $record->photo_path !== null ? $photos->read($record->photo_path) : null;
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Length' => (string) strlen($bytes),
        ]);
    }
}
