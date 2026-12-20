<?php

namespace App\Http\Controllers;

use App\Models\InseminationRecord;
use App\Policies\CattleAgentPermissionPolicy;
use App\Services\InseminationReviewFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** F7: show saved versions and coordinate corrections through the existing review flow. */
class InseminationCorrectionController extends Controller
{
    public function __construct(
        private readonly CattleAgentPermissionPolicy $policy,
        private readonly InseminationReviewFlow $flow,
    ) {}

    public function show(Request $request, InseminationRecord $insemination): View
    {
        $actor = $request->user();
        $cattle = $insemination->cattle;
        $this->policy->viewRecords($actor, $cattle)->authorize();
        $owner = Gate::forUser($actor)->allows('view', $cattle);
        abort_unless($owner || $insemination->agent_id === $actor->id, 404);

        return view('insemination.show', [
            'record' => $insemination,
            'cattle' => $cattle,
            'revisions' => $insemination->revisions()->paginate(12),
            'canCorrect' => $insemination->agent_id === $actor->id && $this->policy->recordService($actor, $cattle)->allowed(),
        ]);
    }

    public function edit(Request $request, InseminationRecord $insemination): View
    {
        $this->authorizeCorrection($request, $insemination);

        return view('insemination.edit', [
            'record' => $insemination,
            'cattle' => $insemination->cattle,
            'draft' => [
                'service_date' => $insemination->service_date->toDateString(),
                'sire_reference' => $insemination->sire_reference,
                'cost' => $insemination->cost,
                'notes' => $insemination->notes,
                'version' => $insemination->version,
            ],
            'review' => null,
            'message' => null,
        ]);
    }

    public function update(Request $request, InseminationRecord $insemination): View|RedirectResponse
    {
        $this->authorizeCorrection($request, $insemination);
        $data = $request->validate([
            'intent' => ['required', 'in:review,save'],
            'version' => ['required', 'integer', 'min:1'],
            'service_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
            'sire_reference' => ['required', 'string', 'max:120'],
            'cost' => ['required', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reason' => ['required', 'string', 'max:500'],
            'review_token' => ['nullable', 'uuid'],
            'acknowledged' => ['sometimes', 'boolean'],
        ]);
        $actor = $request->user();
        $cattle = $insemination->cattle;
        $result = $data['intent'] === 'review'
            ? $this->flow->review($actor, $cattle, $data, $request->session(), $insemination)
            : $this->flow->submit($actor, $cattle, $data, $request->session(), $insemination);

        if ($result['record'] !== null) {
            return redirect()->route('inseminations.show', $result['record'])->with('status', __('f7.corrected'));
        }

        return view('insemination.edit', [
            'record' => $insemination,
            'cattle' => $cattle,
            'draft' => $result['draft'],
            'review' => $result['review'],
            'message' => $result['message'],
        ]);
    }

    private function authorizeCorrection(Request $request, InseminationRecord $record): void
    {
        $this->policy->recordService($request->user(), $record->cattle)->authorize();
        abort_unless($record->agent_id === $request->user()->id, 404);
    }
}
