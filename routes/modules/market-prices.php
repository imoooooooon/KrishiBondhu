<?php

use App\Http\Controllers\Contributor\MarketPriceController;
use App\Http\Controllers\Contributor\SpecialProductController as ContributorSpecialProductController;
use App\Http\Controllers\MarketLocationController;
use App\Http\Controllers\MarketPriceController as PublicMarketPriceController;
use App\Http\Controllers\PriceComparisonController;
use App\Http\Controllers\PriceTrendController;
use App\Http\Controllers\SpecialProductController;
use Illuminate\Support\Facades\Route;

/*
| Market prices and market locations.
| IA.md §5.5. Features: F11–F14. Markets themselves are managed in admin.php.
| Access: viewing is public; /contributor/* needs the market price contributor role.
*/

// Price tracking, comparison and trends (public) — F11, F13, F14
Route::get('/market-prices', [PublicMarketPriceController::class, 'index'])->name('market-prices.index');
// The comparison may also call OSRM and Nominatim (the visitor's location), so it gets its own 30 pages a minute.
Route::get('/market-prices/compare', [PriceComparisonController::class, 'index'])
    ->middleware('throttle:30,1,market-price-compare')->name('market-prices.compare');
Route::get('/market-prices/trends', [PriceTrendController::class, 'index'])->name('market-prices.trends');

// Markets and distance (public) — F12. "map" must stay above {market}. The list and market pages may call the free
// OpenStreetMap services (OSRM routes, Nominatim place search), so each visitor gets 30 pages a minute.
Route::get('/markets', [MarketLocationController::class, 'index'])
    ->middleware('throttle:30,1,markets-distance')->name('markets.index');
Route::get('/markets/map', [MarketLocationController::class, 'map'])
    ->middleware('throttle:30,1,markets-distance')->name('markets.map');
Route::get('/markets/{market}', [MarketLocationController::class, 'show'])->whereNumber('market')
    ->middleware('throttle:30,1,markets-distance')->name('markets.show');

// Special products (public) — an addition to F11, issue #71: unusual products a contributor saw at a market, shown
// as breaking news on the home page. Withdrawn ones are not found. The photo comes from the private disk.
Route::get('/special-products/{special}', [SpecialProductController::class, 'show'])->whereNumber('special')
    ->name('special-products.show');
Route::get('/special-products/{special}/photo/{variant}', [SpecialProductController::class, 'photo'])
    ->whereNumber('special')->whereIn('variant', ['thumb', 'display'])->name('special-products.photo');

// Contributor price entry — F11. Signed in here; the contributor role, ownership and the 7-day correction window are
// checked by MarketPricePolicy. History is kept: "destroy" withdraws an entry (soft delete with a reason), it never
// erases it. Per account: 20 new prices and 30 corrections or withdrawals per minute.
Route::middleware('auth')->group(function () {
    Route::resource('contributor/prices', MarketPriceController::class)->names('contributor.prices')
        ->parameters(['prices' => 'price'])->only(['index', 'create', 'edit']);
    Route::post('/contributor/prices', [MarketPriceController::class, 'store'])
        ->middleware('throttle:20,1,market-price-create')->name('contributor.prices.store');
    Route::match(['put', 'patch'], '/contributor/prices/{price}', [MarketPriceController::class, 'update'])
        ->middleware('throttle:30,1,market-price-change')->name('contributor.prices.update');
    Route::delete('/contributor/prices/{price}', [MarketPriceController::class, 'destroy'])
        ->middleware('throttle:30,1,market-price-change')->name('contributor.prices.destroy');

    // Special products: same role, ownership and 7-day window rules (SpecialProductPolicy). Per account: 10 new
    // special products and 30 corrections or withdrawals per minute, and at most 10 new ones a day.
    Route::resource('contributor/special-products', ContributorSpecialProductController::class)
        ->names('contributor.special-products')->parameters(['special-products' => 'special'])->only(['index', 'create', 'edit']);
    Route::post('/contributor/special-products', [ContributorSpecialProductController::class, 'store'])
        ->middleware('throttle:10,1,special-product-create')->name('contributor.special-products.store');
    Route::match(['put', 'patch'], '/contributor/special-products/{special}', [ContributorSpecialProductController::class, 'update'])
        ->middleware('throttle:30,1,special-product-change')->name('contributor.special-products.update');
    Route::delete('/contributor/special-products/{special}', [ContributorSpecialProductController::class, 'destroy'])
        ->middleware('throttle:30,1,special-product-change')->name('contributor.special-products.destroy');
});
