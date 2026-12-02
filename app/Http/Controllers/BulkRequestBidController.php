<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkRequests\DecideBulkRequestRequest;
use App\Http\Requests\BulkRequests\StoreBidRequest;
use App\Models\Bid;
use App\Models\BulkRequest;
use App\Services\BulkRequestService;
use Illuminate\Http\RedirectResponse;

/**
 * F2: farmers' offers on a bulk request, and the buyer's selection of one offer.
 * Routes: bulk-requests.bids.store and bulk-requests.bids.accept (routes/modules/marketplace.php).
 * The {bid} in the URL is resolved only among THIS request's offers (scoped binding), so an offer id from
 * another request gives 404 before anything else happens.
 */
class BulkRequestBidController extends Controller
{
    public function __construct(private readonly BulkRequestService $requests) {}

    /** A farmer sends their one, final offer. StoreBidRequest has checked the role and the input. */
    public function store(StoreBidRequest $request, BulkRequest $bulkRequest): RedirectResponse
    {
        [$bid, $created] = $this->requests->submitBid($request->user(), $bulkRequest, $request->bidData(), $request->validated('submission_token'));

        return redirect()->route('bulk-requests.show', $bulkRequest)->with('status', $created
            ? __('Offer submitted: :offer. The buyer can now compare it. You will see the outcome here.', ['offer' => $bid->reference()])
            : __('Your offer :offer was already sent. Nothing was sent twice.', ['offer' => $bid->reference()]));
    }

    /** The buyer selects this offer, after the confirmation box. */
    public function accept(DecideBulkRequestRequest $request, BulkRequest $bulkRequest, Bid $bid): RedirectResponse
    {
        $this->requests->accept($request->user(), $bulkRequest, $bid, $request->version());

        return redirect()->route('bulk-requests.show', $bulkRequest)
            ->with('status', __('You selected :offer. The agreed terms are saved below. No payment was made and no stock was reserved.', ['offer' => $bid->reference()]));
    }
}
