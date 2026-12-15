<?php

namespace Tests\Feature\SpecialProducts;

use App\Models\Market;
use App\Models\MarketPrice;
use App\Models\Role;
use App\Models\SpecialProduct;
use App\Models\User;
use Illuminate\Support\Str;

/** Shared test data for the special product tests (issue #71). The migrations insert the real markets, Mawa Ghat included. */
trait SpecialProductHelpers
{
    protected function contributor(): User
    {
        return User::factory()->withRoles(Role::PRICE_CONTRIBUTOR)->create();
    }

    protected function mawaGhat(): Market
    {
        return Market::where('name', 'Mawa Ghat')->firstOrFail();
    }

    /** @return array<string, mixed> a complete, valid "Record a special product" form */
    protected function validForm(array $overrides = []): array
    {
        return array_merge([
            'market_id' => $this->mawaGhat()->id,
            'seen_on' => MarketPrice::today(),
            'title' => 'মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ!',
            'product_name' => 'Hilsa, 30 kg',
            'item_code' => 'fish_hilsa',
            'unit_price' => '250000',
            'unit' => 'piece',
            'story' => 'Caught in the Padma at dawn. Sold within an hour.',
            'submission_token' => (string) Str::uuid(),
        ], $overrides);
    }

    /** @return array<string, mixed> a complete, valid correction form for $special */
    protected function editForm(SpecialProduct $special, array $overrides = []): array
    {
        return array_merge([
            'version' => $special->version,
            'title' => $special->title,
            'product_name' => $special->product_name,
            'item_code' => $special->item_code,
            'unit_price' => (string) $special->unit_price,
            'unit' => $special->unit,
            'story' => $special->story,
        ], $overrides);
    }
}
