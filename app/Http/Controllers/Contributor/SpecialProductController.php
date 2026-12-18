<?php

namespace App\Http\Controllers\Contributor;

use App\Http\Controllers\Controller;
use App\Http\Requests\SpecialProducts\StoreSpecialProductRequest;
use App\Http\Requests\SpecialProducts\UpdateSpecialProductRequest;
use App\Http\Requests\SpecialProducts\WithdrawSpecialProductRequest;
use App\Models\Market;
use App\Models\SpecialProduct;
use App\Services\SpecialProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * A market price contributor's own special products (issue #71, an addition to F11). Routes:
 * routes/modules/market-prices.php, names contributor.special-products.*.
 * Who may act -> SpecialProductPolicy; valid input -> Form Requests; saving and photos -> SpecialProductService.
 */
class SpecialProductController extends Controller
{
    public function __construct(private readonly SpecialProductService $specials) {}

    /** "My special products", latest first, 15 per page. */
    public function index(Request $request): View
    {
        Gate::authorize('create', SpecialProduct::class);

        $specials = SpecialProduct::query()
            ->recordedBy($request->user())
            ->with('market')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(SpecialProduct::PER_PAGE);

        return view('contributor.special-products.index', ['specials' => $specials]);
    }

    public function create(): View
    {
        Gate::authorize('create', SpecialProduct::class);

        return view('contributor.special-products.create', [
            'markets' => Market::options(),
            'marketWords' => Market::searchWords(),
            'submissionToken' => (string) Str::uuid(), // one per opened form: a double tap records one special product
        ]);
    }

    public function store(StoreSpecialProductRequest $request): RedirectResponse
    {
        [$special, $created] = $this->specials->record(
            $request->user(), $request->specialData(), $request->validated('submission_token'), $request->photo(),
        );

        return redirect()->route('special-products.show', $special)->with('status', $created
            ? __('Special product recorded. It is breaking news on the home page for :days days.', ['days' => SpecialProduct::BREAKING_DAYS])
            : __('This special product was already recorded from your earlier submission. Nothing was added twice.'));
    }

    /** Correct or withdraw one own special product. Another contributor's: 404; older than the window: 403. */
    public function edit(Request $request, SpecialProduct $special): View
    {
        Gate::authorize('update', $special);

        return view('contributor.special-products.edit', [
            'special' => $special->load('market'),
            'confirmWithdraw' => $request->query('confirm') === 'withdraw',
        ]);
    }

    public function update(UpdateSpecialProductRequest $request, SpecialProduct $special): RedirectResponse
    {
        $this->specials->correct(
            $special, $request->version(), $request->specialData(), $request->photo(), $request->removePhoto(), $request->submittedText(),
        );

        return redirect()->route('special-products.show', $special)->with('status', __('Special product corrected.'));
    }

    public function destroy(WithdrawSpecialProductRequest $request, SpecialProduct $special): RedirectResponse
    {
        $this->specials->withdraw($special, $request->version(), $request->reason());

        return redirect()->route('contributor.special-products.index')
            ->with('status', __('Special product withdrawn. It no longer appears anywhere.'));
    }
}
