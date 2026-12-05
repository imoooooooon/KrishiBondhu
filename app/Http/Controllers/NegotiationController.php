<?php

namespace App\Http\Controllers;

use App\Http\Requests\Negotiations\OpenPriceOfferRequest;
use App\Http\Requests\Negotiations\RespondToPriceOfferRequest;
use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\PriceOffer;
use App\Services\NegotiationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * F3: limited bulk price negotiation (SRS "NegotiationController"). Routes: marketplace.offers.store (crops),
 * shop.offers.store (farm supplies), negotiations.* (inbox, thread, replies). Spec: docs/features/F3-….md.
 *
 * This controller only coordinates. Who may act -> PriceOfferPolicy (via Gate and the Form Requests), number
 * formats -> Form Requests, the limits, turns, locks and the agreement -> NegotiationService.
 * One thread page serves crops and supplies.
 */
class NegotiationController extends Controller
{
    public function __construct(private readonly NegotiationService $negotiations) {}

    /**
     * "My negotiations": every thread where I am the buyer or the seller, most recently updated first, 12 per page.
     * Tabs: all, your turn, completed. Cards read the copied item name and terms, never the item's private settings.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', PriceOffer::class);
        $user = $request->user();

        $filter = $request->query('filter', 'all');
        if (! in_array($filter, PriceOffer::FILTERS, true)) {
            $filter = 'all';
        }

        $offers = PriceOffer::query()
            ->involving($user)
            ->when($filter === 'your-turn', fn ($q) => $q->turnOf($user))
            ->when($filter === 'completed', fn ($q) => $q->finished())
            // Two small queries for the whole page (not one per card), to tell whether an open thread is still valid.
            ->with(['cropListing', 'agriculturalProduct'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(PriceOffer::PER_PAGE)
            ->withQueryString();

        return view('negotiations.index', [
            'offers' => $offers,
            'filter' => $filter,
            'yourTurnCount' => PriceOffer::query()->involving($user)->turnOf($user)->count(),
        ]);
    }

    /** One thread: terms, the current proposal and its subtotal, what I can do, then the timeline. */
    public function show(Request $request, PriceOffer $negotiation): View
    {
        Gate::authorize('view', $negotiation);

        $negotiation->load(['cropListing', 'agriculturalProduct', 'order']); // order: F5, once the agreement was ordered
        $confirm = $request->query('confirm');

        return view('negotiations.show', [
            'offer' => $negotiation,
            'viewer' => $request->user(),
            'events' => $negotiation->events()->paginate(PriceOffer::EVENTS_PER_PAGE)->fragment('history'),
            'confirm' => in_array($confirm, ['decline', 'withdraw'], true) ? $confirm : null,
            'responseToken' => (string) Str::uuid(), // a new token for every page view, so each reply form is distinct
        ]);
    }

    /** "Send bulk offer" on a public crop page (marketplace.offers.store). */
    public function storeForCrop(OpenPriceOfferRequest $request, CropListing $listing): RedirectResponse
    {
        return $this->open($request, $listing);
    }

    /** "Send bulk offer" on a public farm-supply page (shop.offers.store). */
    public function storeForProduct(OpenPriceOfferRequest $request, AgriculturalProduct $product): RedirectResponse
    {
        return $this->open($request, $product);
    }

    public function counter(RespondToPriceOfferRequest $request, PriceOffer $negotiation): RedirectResponse
    {
        return $this->respond($request, $negotiation);
    }

    public function accept(RespondToPriceOfferRequest $request, PriceOffer $negotiation): RedirectResponse
    {
        return $this->respond($request, $negotiation);
    }

    public function reject(RespondToPriceOfferRequest $request, PriceOffer $negotiation): RedirectResponse
    {
        return $this->respond($request, $negotiation);
    }

    public function withdraw(RespondToPriceOfferRequest $request, PriceOffer $negotiation): RedirectResponse
    {
        return $this->respond($request, $negotiation);
    }

    private function open(OpenPriceOfferRequest $request, CropListing|AgriculturalProduct $item): RedirectResponse
    {
        [$offer, $result] = $this->negotiations->open(
            $request->user(),
            $item,
            $request->validated('quantity'),
            $request->validated('unit_price'),
            $request->validated('submission_token'),
        );

        $party = $item instanceof CropListing ? __('the farmer') : __('the seller');

        return redirect()->route('negotiations.show', $offer)->with('status', match ($result) {
            NegotiationService::OPENED => __('Your offer was sent. Now :party can accept it, decline it or reply with another price.', ['party' => $party]),
            NegotiationService::ALREADY_OPEN => __('You already have an open negotiation for this item, shown below. Your new price was not sent.'),
            default => __('This offer was already sent from your earlier submission. Nothing was sent twice.'),
        });
    }

    private function respond(RespondToPriceOfferRequest $request, PriceOffer $offer): RedirectResponse
    {
        $action = $request->action();
        $saved = $this->negotiations->respond(
            $request->user(),
            $offer,
            $action,
            (int) $request->validated('version'),
            $request->validated('response_token'),
            $request->validated('unit_price'),
        );

        return redirect()->route('negotiations.show', $saved)->with('status', match ($action) {
            'counter' => __('Your counteroffer was sent. It is now the other side’s turn.'),
            'accept' => __('Price agreed. The agreement below is saved.'),
            'decline' => __('You declined. This negotiation is closed.'),
            default => __('You withdrew your proposal. This negotiation is closed.'),
        });
    }
}
