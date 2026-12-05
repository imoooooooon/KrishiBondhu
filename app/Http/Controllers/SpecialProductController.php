<?php

namespace App\Http\Controllers;

use App\Models\MarketPrice;
use App\Models\SpecialProduct;
use App\Services\CropListingPhotoService;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public page of a special product (route special-products.show) and its photo (special-products.photo).
 * Anyone may see them until the special product is withdrawn: a withdrawn one is not found (SoftDeletes), so the
 * page and the photo disappear together. The contributor's name is never shown.
 */
class SpecialProductController extends Controller
{
    public function show(SpecialProduct $special): View
    {
        $special->load('market');

        // The usual price of the same F11 product at the same market: the latest actual retail price of the last
        // 30 days, so the visitor sees how special the special price is. Null when nobody recorded one.
        $usual = $special->item_code === null ? null : MarketPrice::query()
            ->where('market_id', $special->market_id)
            ->where('item_code', $special->item_code)
            ->where('price_type', 'retail')
            ->where('is_estimate', false)
            ->where('price_date', '>=', now(MarketPrice::TIMEZONE)->subDays(29)->toDateString())
            ->where('price_date', '<=', MarketPrice::today())
            ->orderByDesc('price_date')
            ->orderByDesc('id')
            ->first();

        return view('special-products.show', ['special' => $special, 'usual' => $usual]);
    }

    public function photo(SpecialProduct $special, string $variant, CropListingPhotoService $photos): Response
    {
        abort_unless($special->hasPhoto(), 404);

        // $variant is limited to thumb|display by the route.
        $bytes = $photos->read($variant === 'thumb' ? $special->photo_thumbnail_path : $special->photo_path);
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg', // every stored variant is a JPEG we encoded ourselves
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store', // withdrawing takes effect on the next request
            'Content-Length' => (string) strlen($bytes),
        ]);
    }
}
