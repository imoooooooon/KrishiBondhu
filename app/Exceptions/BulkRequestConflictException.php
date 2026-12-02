<?php

namespace App\Exceptions;

use App\Models\BulkRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * A bulk request decision or offer could not be applied because the request changed in the meantime
 * (F2 spec §13, §16): a new offer arrived, it was closed or another offer was selected, it expired,
 * or the offered lot changed. Thrown by BulkRequestService; nothing was saved.
 *
 * Laravel calls render() automatically: the person gets a 409 page with the reason and a link to the
 * current version of the request, so they can decide again on up-to-date information.
 */
class BulkRequestConflictException extends RuntimeException
{
    public function __construct(public readonly BulkRequest $bulkRequest, public readonly string $reason)
    {
        parent::__construct('The bulk request changed: '.$reason);
    }

    public function render(Request $request): Response
    {
        return response()->view('bulk-requests.conflict', [
            'bulkRequest' => $this->bulkRequest,
            'reason' => $this->reason,
        ], 409);
    }
}
