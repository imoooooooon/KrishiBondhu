<?php

namespace App\Http\Requests\BulkRequests;

use App\Models\BulkRequest;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The buyer's decision on a request: select an offer (bulk-requests.bids.accept) or close without selecting
 * (bulk-requests.close). Buyer only (others 404, checked before anything about the request's state).
 * "version" is the number the page was opened with: a decision taken on an out-of-date page is refused (409).
 * "confirm" is set only by the confirmation box, so one stray click cannot decide.
 */
class DecideBulkRequestRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('manage', $this->bulkRequest());
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'confirm' => ['accepted'],
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function bulkRequest(): BulkRequest
    {
        return $this->route('bulkRequest');
    }

    public function messages(): array
    {
        return [
            'version.required' => __('This page is out of date. Open the request again.'),
            'version.integer' => __('This page is out of date. Open the request again.'),
            'confirm.accepted' => __('Please confirm your decision first.'),
        ];
    }
}
