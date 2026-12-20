<?php

namespace App\Http\Controllers;

use App\Models\Cattle;
use App\Policies\CattleAgentPermissionPolicy;
use App\Services\InseminationReviewFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** F7: the new-record form delegates the review and transaction to the existing services. */
class InseminationCreateController extends Controller
{
    public function __construct(
        private readonly CattleAgentPermissionPolicy $policy,
        private readonly InseminationReviewFlow $flow,
    ) {}

    public function create(Request $request, Cattle $cattle): View
    {
        $this->policy->recordService($request->user(), $cattle)->authorize();

        return view('insemination.create', [
            'cattle' => $cattle,
            'draft' => ['service_date' => now('Asia/Dhaka')->toDateString(), 'submission_token' => (string) Str::uuid()],
            'review' => null,
            'message' => null,
        ]);
    }

    public function store(Request $request, Cattle $cattle): View|RedirectResponse
    {
        $actor = $request->user();
        $this->policy->recordService($actor, $cattle)->authorize();
        $data = $request->validate([
            'intent' => ['required', 'in:review,save'],
            'service_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
            'sire_reference' => ['required', 'string', 'max:120'],
            'cost' => ['required', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'submission_token' => ['required', 'uuid'],
            'review_token' => ['nullable', 'uuid'],
            'acknowledged' => ['sometimes', 'boolean'],
        ]);
        $result = $data['intent'] === 'review'
            ? $this->flow->review($actor, $cattle, $data, $request->session())
            : $this->flow->submit($actor, $cattle, $data, $request->session());

        if ($result['record'] !== null) {
            return redirect()->route('cattle.inseminations.index', $cattle)->with('status', __('f7.saved'));
        }

        return view('insemination.create', [
            'cattle' => $cattle,
            'draft' => $result['draft'],
            'review' => $result['review'],
            'message' => $result['message'],
        ]);
    }
}
