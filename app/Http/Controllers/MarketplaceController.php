<?php

namespace App\Http\Controllers;

use App\Http\Requests\CropListings\SearchCropsRequest;
use App\Models\CropListing;
use App\Models\PriceOffer;
use App\Models\SpecialProduct;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\View;

/**
 * Public crop marketplace (marketplace.index, marketplace.show). Built for F1: browsing published listings.
 * F2 adds the search filters to the index page (crop name, area, quality, unit, price per unit).
 * F3 adds the bulk offer box to the crop page; F5 (cart and orders) adds to these pages later.
 * Only published listings are ever read here; removed ones are excluded by SoftDeletes. Signing in never
 * widens what is shown: a farmer does not see their own hidden listings here.
 */
class MarketplaceController extends Controller
{
    /**
     * Published crops matching the filters, newest first, 12 per page. Without filters this is exactly the F1 list.
     * Only the cover photo is loaded for each card. The filters stay in the page links (withQueryString).
     * A wrong filter shows the page again with the error and NO results, never an unfiltered list.
     */
    public function index(SearchCropsRequest $request): View
    {
        if ($validator = $request->failedValidator()) {
            // The form components read $errors, which is shared with every view.
            view()->share('errors', (new ViewErrorBag)->put('default', $validator->errors()));

            return view('marketplace.index', [
                'listings' => new LengthAwarePaginator([], 0, CropListing::PER_PAGE),
                'filters' => $request->submittedFilters(),
                'invalidFilters' => true,
            ]);
        }

        $filters = $request->filters();

        $listings = CropListing::query()
            ->published()
            ->search($filters)
            ->with('coverPhoto')
            ->orderByDesc('published_at')
            ->orderByDesc('id') // same time: always the same order
            ->paginate(CropListing::PER_PAGE)
            ->withQueryString();

        return view('marketplace.index', ['listings' => $listings, 'filters' => $filters, 'invalidFilters' => false,
            // Breaking special products from markets (issue #71, Jarif), shown above the listings.
            'specials' => SpecialProduct::breaking()->with('market')->limit(SpecialProduct::SHOWN_LIMIT)->get(),
        ]);
    }

    /**
     * One published listing. Unpublished, removed and unknown listings all give the same 404,
     * so the page never reveals which one it was.
     * ?photo={id} chooses the large photo, so the gallery also works without JavaScript.
     */
    public function show(Request $request, CropListing $listing): View
    {
        Gate::authorize('viewPublic', $listing);

        $listing->load(['photos', 'deliveryOptions']);
        $selected = $listing->photos->firstWhere('id', (int) $request->query('photo')) ?? $listing->photos->first();

        $more = CropListing::query()
            ->published()
            ->whereKeyNot($listing->id)
            ->with('coverPhoto')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(4)
            ->get();

        return view('marketplace.show', [
            'listing' => $listing,
            'selectedPhoto' => $selected,
            'moreListings' => $more,
            'isOwner' => $request->user()?->id === $listing->farmer_id,
            // F3: the viewer's open negotiation on this lot (the page links to it instead of a second offer form),
            // and a new token for the offer form, so a double tap opens one negotiation.
            'openOffer' => PriceOffer::stillOpenFor($request->user(), $listing),
            'offerToken' => (string) Str::uuid(),
            'cartToken' => (string) Str::uuid(), // F5: the "Add to cart" form's own token (a double tap adds once)
        ]);
    }
}
