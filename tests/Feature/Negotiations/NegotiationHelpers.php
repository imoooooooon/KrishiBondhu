<?php

namespace Tests\Feature\Negotiations;

use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\PriceOffer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Shared test data for the F3 tests. The default crop lot is spec §1/§19: 400 kg of potatoes at ৳40/kg, bulk offers
 * from 50 kg, private minimum ৳32/kg. The default supply is a bag product at ৳450, from 10 bags, minimum ৳400.
 */
trait NegotiationHelpers
{
    protected function farmer(): User
    {
        return User::factory()->withRoles(Role::FARMER)->create();
    }

    protected function buyer(): User
    {
        return User::factory()->withRoles(Role::BUYER)->create();
    }

    protected function seller(): User
    {
        return User::factory()->withRoles(Role::SELLER)->create();
    }

    protected function cropLot(?User $farmer = null, array $overrides = []): CropListing
    {
        return CropListing::factory()->for($farmer ?? $this->farmer(), 'farmer')->withBulk('50.000', '32.00')
            ->create(array_merge(['crop_name' => 'Potato — Diamant', 'quantity' => '400.000', 'price_per_unit' => '40.00'], $overrides))
            ->fresh();
    }

    protected function supply(?User $seller = null, array $overrides = []): AgriculturalProduct
    {
        return AgriculturalProduct::factory()->for($seller ?? $this->seller(), 'seller')->withBulk('10.000', '400.00')
            ->create(array_merge(['name' => 'Organic compost', 'unit_code' => 'bag', 'unit_price' => '450.00', 'stock_quantity' => '60.000'], $overrides))
            ->fresh();
    }

    protected function offerRoute(CropListing|AgriculturalProduct $item): string
    {
        return $item instanceof CropListing ? route('marketplace.offers.store', $item) : route('shop.offers.store', $item);
    }

    protected function publicPage(CropListing|AgriculturalProduct $item): string
    {
        return $item instanceof CropListing ? route('marketplace.show', $item) : route('shop.show', $item);
    }

    /** POST the "Send bulk offer" form from the item's public page. */
    protected function sendOffer(User $buyer, CropListing|AgriculturalProduct $item, string $quantity, string $price, ?string $token = null): TestResponse
    {
        return $this->actingAs($buyer)->from($this->publicPage($item))->post($this->offerRoute($item), [
            'submission_token' => $token ?? (string) Str::uuid(),
            'quantity' => $quantity,
            'unit_price' => $price,
        ]);
    }

    /** Open a negotiation and return it (fails the test if it was not created). */
    protected function open(User $buyer, CropListing|AgriculturalProduct $item, string $quantity = '100', string $price = '35'): PriceOffer
    {
        $this->sendOffer($buyer, $item, $quantity, $price)->assertSessionHasNoErrors()->assertRedirect();

        return PriceOffer::query()->where('buyer_id', $buyer->id)->latest('id')->firstOrFail();
    }

    /**
     * POST a reply. $action: counter | accept | reject | withdraw (the route names). The current version and a new
     * token are used unless $fields overrides them.
     */
    protected function reply(User $actor, PriceOffer $offer, string $action, array $fields = []): TestResponse
    {
        $offer = $offer->fresh();

        return $this->actingAs($actor)->from(route('negotiations.show', $offer))->post(route('negotiations.'.$action, $offer), array_merge([
            'version' => $offer->version,
            'response_token' => (string) Str::uuid(),
            'confirm' => '1',
        ], $fields));
    }

    /** @return list<string> the timeline event kinds, oldest first */
    protected function kinds(PriceOffer $offer): array
    {
        return $offer->events()->pluck('kind')->all();
    }
}
