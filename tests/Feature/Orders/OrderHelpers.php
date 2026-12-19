<?php

namespace Tests\Feature\Orders;

use App\Models\AgriculturalProduct;
use App\Models\CartItem;
use App\Models\CropListing;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Shared test data for the F5 tests. The default crop is spec §1: Karim's 12.500 kg of potatoes at ৳40/kg.
 * The default supply is 60 bags of compost at ৳450/bag. Forms are sent exactly like the pages send them.
 */
trait OrderHelpers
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

    protected function crop(?User $farmer = null, array $overrides = []): CropListing
    {
        return CropListing::factory()->for($farmer ?? $this->farmer(), 'farmer')
            ->create(array_merge(['crop_name' => 'Potato — Diamant', 'quantity' => '12.500', 'price_per_unit' => '40.00'], $overrides))->fresh();
    }

    protected function supply(?User $seller = null, array $overrides = []): AgriculturalProduct
    {
        return AgriculturalProduct::factory()->for($seller ?? $this->seller(), 'seller')
            ->create(array_merge(['name' => 'Organic compost', 'unit_code' => 'bag', 'unit_price' => '450.00', 'stock_quantity' => '60.000'], $overrides))->fresh();
    }

    protected function addToCart(User $buyer, CropListing|AgriculturalProduct $item, string $quantity, ?string $token = null): TestResponse
    {
        return $this->actingAs($buyer)->from($item->publicUrl())->post(route('cart.items.store'), [
            'item_type' => $item instanceof CropListing ? 'crop' : 'supply',
            'item_id' => $item->id,
            'cart_quantity' => $quantity,
            'cart_token' => $token ?? (string) Str::uuid(),
        ]);
    }

    protected function line(User $buyer, CropListing|AgriculturalProduct $item): ?CartItem
    {
        return CartItem::query()->whereHas('cart', fn ($q) => $q->where('buyer_id', $buyer->id))
            ->where($item instanceof CropListing ? 'crop_listing_id' : 'agricultural_product_id', $item->id)->first();
    }

    /** Open the review page and return [response, review token or null when there is no Confirm button]. */
    protected function review(User $buyer, array $query): array
    {
        $response = $this->actingAs($buyer)->get(route('checkout.show', $query));
        preg_match('/name="review_token" value="([^"]+)"/', $response->getContent(), $m);

        return [$response, $m[1] ?? null];
    }

    /** Review the buyer's cart group for this item's seller. */
    protected function reviewGroup(User $buyer, CropListing|AgriculturalProduct $item): array
    {
        return $this->review($buyer, ['seller' => $item->offerOwnerId(), 'catalog' => $item instanceof CropListing ? 'crop' : 'supply']);
    }

    /** The address is only used (and only kept) when somebody delivers to the buyer. */
    protected function confirm(User $buyer, string $token, ?string $address = 'House 4, Road 2, beside the mosque'): TestResponse
    {
        return $this->actingAs($buyer)->from(route('checkout.show'))->post(route('checkout.store'), ['review_token' => $token, 'delivery_address' => $address]);
    }

    /** Add, review and confirm in one go; returns the new order. */
    protected function buy(User $buyer, CropListing|AgriculturalProduct $item, string $quantity): Order
    {
        $this->addToCart($buyer, $item, $quantity)->assertSessionHasNoErrors();
        [, $token] = $this->reviewGroup($buyer, $item);
        $this->assertNotNull($token, 'the review should allow confirming');
        $this->confirm($buyer, $token)->assertSessionHasNoErrors();

        return Order::query()->purchasedBy($buyer)->latest('id')->firstOrFail();
    }

    protected function stock(CropListing|AgriculturalProduct $item): string
    {
        $fresh = $item->fresh() ?? $item::withTrashed()->find($item->id);

        return (string) ($item instanceof CropListing ? $fresh->quantity : $fresh->stock_quantity);
    }

    protected function cancel(User $buyer, Order $order, array $fields = []): TestResponse
    {
        return $this->actingAs($buyer)->from(route('orders.show', $order))
            ->post(route('orders.cancel', $order), array_merge(['version' => $order->fresh()->version, 'confirm' => '1'], $fields));
    }

    protected function advance(User $seller, Order $order, string $status, array $fields = []): TestResponse
    {
        $route = $order->catalog === Order::CATALOG_CROP ? 'farmer.orders.status' : 'seller.orders.status';

        return $this->actingAs($seller)->patch(route($route, $order), array_merge(['version' => $order->fresh()->version, 'status' => $status], $fields));
    }
}
