<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkRequests\DecideBulkRequestRequest;
use App\Http\Requests\BulkRequests\StoreBulkRequestRequest;
use App\Models\Bid;
use App\Models\BulkRequest;
use App\Models\CropListing;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Services\BulkRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * F2: bulk requests. Routes: routes/modules/marketplace.php, names bulk-requests.*.
 * Spec: docs/features/F2-crop-search-and-bulk-requests.md. Offers are in BulkRequestBidController.
 *
 * This controller only coordinates. Who may act -> BulkRequestPolicy, valid input -> Form Requests,
 * locked writes and the rules about open, closed, awarded and expired -> BulkRequestService.
 */
class BulkRequestController extends Controller
{
    /** The tabs on the requests page. "mine" is for everyone; the two farmer tabs need the Farmer role. */
    public const VIEWS = ['mine', 'open', 'my-bids'];

    public function __construct(private readonly BulkRequestService $requests) {}

    /**
     * One page with up to three tabs (?view=mine|open|my-bids): My requests (as a buyer), Open requests
     * (farmers: other people's requests that still take offers) and My offers (farmers: with their outcome).
     * An unknown or not-allowed tab falls back to the default; it never widens what is shown.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $isFarmer = Gate::allows('browseAsFarmer', BulkRequest::class);
        $allowed = $isFarmer ? self::VIEWS : ['mine'];
        $view = in_array($request->query('view'), $allowed, true) ? $request->query('view') : $this->defaultView($user, $isFarmer);

        $items = match ($view) {
            'open' => BulkRequest::query()->boardFor($user)
                ->withExists(['bids as offered_by_me' => fn ($bids) => $bids->sentBy($user)]),
            'my-bids' => Bid::query()->sentBy($user)->with('bulkRequest.award')
                ->orderByDesc('created_at')->orderByDesc('id'),
            default => BulkRequest::query()->ownedBy($user)->with('award')->withCount('bids')
                ->orderByDesc('created_at')->orderByDesc('id'),
        };

        return view('bulk-requests.index', [
            'view' => $view,
            'isFarmer' => $isFarmer,
            'items' => $items->paginate(BulkRequest::PER_PAGE)->withQueryString(),
        ]);
    }

    /** The empty "Post a bulk request" form, with a new token for every new form. */
    public function create(): View
    {
        Gate::authorize('create', BulkRequest::class);

        return view('bulk-requests.create', ['submissionToken' => (string) Str::uuid()]);
    }

    /** Validate and post. The buyer is always the signed-in user, never a form field. */
    public function store(StoreBulkRequestRequest $request): RedirectResponse
    {
        [$bulkRequest, $created] = $this->requests->post($request->user(), $request->requestData(), $request->validated('submission_token'));

        return redirect()->route('bulk-requests.show', $bulkRequest)->with('status', $created
            ? __('Your request is posted. Farmers can send offers until the end of :date.', ['date' => $bulkRequest->neededByForDisplay()])
            : __('This request was already posted from your earlier submission. Nothing was posted twice.'));
    }

    /**
     * One request. The buyer sees every offer to compare and decide; a farmer sees the request, their own offer
     * (and its outcome) or the offer form. A farmer never receives another farmer's offer in the HTML.
     */
    public function show(Request $request, BulkRequest $bulkRequest): View
    {
        Gate::authorize('view', $bulkRequest);

        $user = $request->user();
        $bulkRequest->load('award');

        if ($bulkRequest->isOwnedBy($user)) {
            return $this->buyerView($request, $bulkRequest);
        }

        return $this->farmerView($user, $bulkRequest);
    }

    /** Close without selecting an offer, after the confirmation box. */
    public function close(DecideBulkRequestRequest $request, BulkRequest $bulkRequest): RedirectResponse
    {
        $this->requests->close($request->user(), $bulkRequest, $request->version());

        return redirect()->route('bulk-requests.show', $bulkRequest)
            ->with('status', __('Request closed without selecting an offer. Farmers can no longer send offers.'));
    }

    private function buyerView(Request $request, BulkRequest $bulkRequest): View
    {
        // Cheapest first, then oldest, 12 per page. Quantity, unit and delivery are the same for every offer.
        $offers = $bulkRequest->bids()
            ->with(['listing.deliveryOptions', 'listing.coverPhoto'])
            ->orderBy('unit_price')
            ->orderBy('id')
            ->paginate(BulkRequest::PER_PAGE, ['*'], 'offers_page')
            ->withQueryString();

        // ?confirm_bid=42 shows the confirmation box for that offer (only offers of THIS request, only while open).
        $confirmBid = null;
        if ($bulkRequest->isAcceptingOffers() && ctype_digit((string) $request->query('confirm_bid'))) {
            $confirmBid = $bulkRequest->bids()->with('listing.deliveryOptions')->whereKey((int) $request->query('confirm_bid'))->first();
        }

        return view('bulk-requests.show', [
            'bulkRequest' => $bulkRequest,
            'isOwner' => true,
            'offers' => $offers,
            'offerCount' => $offers->total(),
            'confirmBid' => $confirmBid,
            'confirmClose' => $request->query('confirm') === 'close' && $bulkRequest->isAcceptingOffers(),
            // F5: the order the selected offer became, if the buyer already ordered it (one order per award).
            'awardOrder' => Order::query()->where('bulk_request_award_id', $bulkRequest->id)->first(),
        ]);
    }

    private function farmerView(User $farmer, BulkRequest $bulkRequest): View
    {
        $myBid = Bid::query()->where('bulk_request_id', $bulkRequest->id)->sentBy($farmer)->with('listing')->first();
        $myBid?->setRelation('bulkRequest', $bulkRequest);

        $canBid = $myBid === null && $bulkRequest->isAcceptingOffers();
        $eligibleLots = $canBid
            ? CropListing::query()->eligibleFor($bulkRequest, $farmer)->orderByDesc('published_at')->orderByDesc('id')->get()
            : collect();

        return view('bulk-requests.show', [
            'bulkRequest' => $bulkRequest,
            'isOwner' => false,
            'myBid' => $myBid,
            'canBid' => $canBid,
            'eligibleLots' => $eligibleLots,
            'hasPublishedLots' => $canBid && $eligibleLots->isEmpty()
                ? CropListing::query()->where('farmer_id', $farmer->id)->published()->exists()
                : true,
            'submissionToken' => (string) Str::uuid(),
            'awardOrder' => $myBid ? Order::query()->where('bulk_request_award_id', $bulkRequest->id)->where('seller_id', $farmer->id)->first() : null,
        ]);
    }

    /** Buyers start on their own requests, farmers on the Open requests board. */
    private function defaultView(User $user, bool $isFarmer): string
    {
        return $isFarmer && ! $user->hasRole(Role::BUYER) ? 'open' : 'mine';
    }
}
