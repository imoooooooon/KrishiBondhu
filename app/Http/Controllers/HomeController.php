<?php

namespace App\Http\Controllers;

use App\Models\SpecialProduct;
use App\Services\HomeHighlightsService;
use Illuminate\View\View;

/**
 * The landing page (route home). Emon's page; Jarif added the "আজ বাজারে" (Today in the markets) slider at the top
 * (issue #71), from real data only: first the special products contributors recorded in the last 3 days (breaking
 * news), then today's highlights from F11 prices, the marketplace and farm jobs (HomeHighlightsService).
 * With no data at all, the slider is not shown and the page is as before.
 */
class HomeController extends Controller
{
    public function __invoke(HomeHighlightsService $highlights): View
    {
        return view('home', [
            'breaking' => SpecialProduct::breaking()->with('market')->limit(SpecialProduct::SLIDER_LIMIT)->get(),
            'highlights' => $highlights->forToday(),
        ]);
    }
}
