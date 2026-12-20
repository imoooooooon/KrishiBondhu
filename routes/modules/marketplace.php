<?php

use App\Http\Controllers\BulkRequestBidController;
use App\Http\Controllers\BulkRequestController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CropListingPhotoController;
use App\Http\Controllers\Farmer\CropListingController;
use App\Http\Controllers\MarketplaceController;
use App\Http\Controllers\NegotiationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReceivedOrderController;
use Illuminate\Support\Facades\Route;

/*
| Crop marketplace, negotiation, cart, checkout, orders and payments.
| IA.md §5.3. Features: F1–F5, F26 (and F3 negotiation reused by F25).
| Access: browsing is public; buying needs auth; /farmer/* needs the farmer role.
*/

// Browse and search (public) — F1 listings, F2 search and filters on the same page.
Route::get('/marketplace', [MarketplaceController::class, 'index'])->name('marketplace.index');
Route::get('/marketplace/crops/{listing}', [MarketplaceController::class, 'show'])->name('marketplace.show');

// Crop listing photos — F1. Private files: the controller checks the listing's visibility on every request.
Route::get('/crop-listing-photos/{photo}/{variant}', [CropListingPhotoController::class, 'show'])
    ->whereNumber('photo')->whereIn('variant', ['thumb', 'display'])->name('crop-listing-photos.show');

// Farmer: manage crop listings — F1. Signed in here; the Farmer role and ownership are checked by CropListingPolicy.
// Writes are rate limited per account (spec §16): 10 new listings and 30 changes per minute.
Route::middleware('auth')->group(function () {
    Route::resource('farmer/listings', CropListingController::class)->names('farmer.listings')
        ->parameters(['listings' => 'listing'])->only(['index', 'create', 'show', 'edit']);
    Route::post('/farmer/listings', [CropListingController::class, 'store'])
        ->middleware('throttle:10,1,crop-listing-create')->name('farmer.listings.store');
    Route::match(['put', 'patch'], '/farmer/listings/{listing}', [CropListingController::class, 'update'])
        ->middleware('throttle:30,1,crop-listing-change')->name('farmer.listings.update');
    Route::delete('/farmer/listings/{listing}', [CropListingController::class, 'destroy'])
        ->middleware('throttle:30,1,crop-listing-change')->name('farmer.listings.destroy');
});

// Farmer: incoming crop orders — F5. Signed in here; the Farmer role and the order's seller are checked by OrderPolicy.
Route::middleware('auth')->group(function () {
    Route::get('/farmer/orders', [ReceivedOrderController::class, 'index'])->name('farmer.orders.index');
    Route::get('/farmer/orders/{order}', [ReceivedOrderController::class, 'show'])->whereNumber('order')->name('farmer.orders.show');
    Route::patch('/farmer/orders/{order}/status', [ReceivedOrderController::class, 'status'])
        ->middleware('throttle:30,1,order-change')->name('farmer.orders.status');
});

// Bulk requests and farmer offers — F2. Signed in here; BulkRequestPolicy decides who sees and does what
// (any account can post a request; offers need the Farmer role; closing and selecting are the buyer's).
// Writes are rate limited per account: 10 new requests and 30 offers or decisions per minute.
Route::middleware('auth')->group(function () {
    Route::get('/bulk-requests', [BulkRequestController::class, 'index'])->name('bulk-requests.index');
    Route::get('/bulk-requests/create', [BulkRequestController::class, 'create'])->name('bulk-requests.create');
    Route::post('/bulk-requests', [BulkRequestController::class, 'store'])
        ->middleware('throttle:10,1,bulk-request-create')->name('bulk-requests.store');
    Route::get('/bulk-requests/{bulkRequest}', [BulkRequestController::class, 'show'])->whereNumber('bulkRequest')->name('bulk-requests.show');
    Route::patch('/bulk-requests/{bulkRequest}/close', [BulkRequestController::class, 'close'])
        ->middleware('throttle:30,1,bulk-request-change')->name('bulk-requests.close');
    Route::post('/bulk-requests/{bulkRequest}/bids', [BulkRequestBidController::class, 'store'])
        ->middleware('throttle:30,1,bulk-request-change')->name('bulk-requests.bids.store');
    // scopeBindings: {bid} must be one of THIS request's offers, otherwise 404.
    Route::post('/bulk-requests/{bulkRequest}/bids/{bid}/accept', [BulkRequestBidController::class, 'accept'])
        ->scopeBindings()->middleware('throttle:30,1,bulk-request-change')->name('bulk-requests.bids.accept');
});

// Limited bulk price negotiation — F3 (crop offers here; product offers in shop.php). Signed in here;
// PriceOfferPolicy decides who may open and read (others 404) and NegotiationService whose turn it is.
// Per account: 10 new offers per minute (successful or not, which also limits guessing the private minimum)
// and 30 replies per minute.
Route::middleware('auth')->group(function () {
    Route::post('/marketplace/crops/{listing}/offers', [NegotiationController::class, 'storeForCrop'])
        ->middleware('throttle:10,1,negotiation-open')->name('marketplace.offers.store');
    Route::get('/negotiations', [NegotiationController::class, 'index'])->name('negotiations.index');
    Route::get('/negotiations/{negotiation}', [NegotiationController::class, 'show'])->whereNumber('negotiation')->name('negotiations.show');
    Route::post('/negotiations/{negotiation}/counter', [NegotiationController::class, 'counter'])
        ->middleware('throttle:30,1,negotiation-reply')->name('negotiations.counter');
    Route::post('/negotiations/{negotiation}/accept', [NegotiationController::class, 'accept'])
        ->middleware('throttle:30,1,negotiation-reply')->name('negotiations.accept');
    Route::post('/negotiations/{negotiation}/reject', [NegotiationController::class, 'reject'])
        ->middleware('throttle:30,1,negotiation-reply')->name('negotiations.reject');
    Route::post('/negotiations/{negotiation}/withdraw', [NegotiationController::class, 'withdraw'])
        ->middleware('throttle:30,1,negotiation-reply')->name('negotiations.withdraw');
});

// Cart (crops and farm supplies share one cart), review and confirm, buyer orders — F5, F25. Signed in here.
// The cart holds no stock; "Confirm order" (checkout.store) is the only step that takes stock. F4 will add delivery
// choice and costs to the checkout page. Per account: 30 cart changes, 10 confirmations, 30 order changes per minute.
Route::middleware('auth')->group(function () {
    Route::get('/cart', [CartController::class, 'show'])->name('cart.show');
    Route::post('/cart/items', [CartController::class, 'store'])->middleware('throttle:30,1,cart-change')->name('cart.items.store');
    Route::patch('/cart/items/{item}', [CartController::class, 'update'])->middleware('throttle:30,1,cart-change')->name('cart.items.update');
    Route::delete('/cart/items/{item}', [CartController::class, 'destroy'])->middleware('throttle:30,1,cart-change')->name('cart.items.destroy');

    Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout.show');
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1,order-confirm')->name('checkout.store');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:30,1,order-change')->name('orders.cancel');
});

// Online payments (provider sandbox) — F26. Starting one needs the order's buyer (OrderPolicy): 10 per minute per account.
Route::post('/orders/{order}/payments', [PaymentController::class, 'store'])->whereNumber('order')
    ->middleware(['auth', 'throttle:10,1,payment-start'])->name('payments.store');
Route::middleware('auth')->group(function () {
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->whereNumber('payment')->name('payments.show');
    Route::post('/payments/{payment}/check', [PaymentController::class, 'check'])->whereNumber('payment')
        ->middleware('throttle:10,1,payment-check')->name('payments.check');
});
// Called from the provider's site. Without the whole "web" group on purpose: no CSRF token can come from there, and
// the browser sends no session cookie with a form posted from another site, so starting a session here would replace
// the buyer's own one and sign them out.
Route::withoutMiddleware('web')->middleware('throttle:60,1,payment-callback')->group(function () {
    Route::post('/payments/callback/success', [PaymentController::class, 'success'])->name('payments.callback.success');
    Route::post('/payments/callback/fail', [PaymentController::class, 'fail'])->name('payments.callback.fail');
    Route::post('/payments/callback/cancel', [PaymentController::class, 'cancel'])->name('payments.callback.cancel');
    Route::post('/payments/ipn', [PaymentController::class, 'ipn'])->name('payments.ipn');
});
