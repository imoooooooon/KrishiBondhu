<?php

namespace Tests\Feature\Orders;

use App\Models\AgriculturalProduct;
use App\Models\BulkRequest;
use App\Models\BulkRequestAward;
use App\Models\CropListing;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\User;
use App\Services\BulkRequestService;
use App\Services\NegotiationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * F5 spec §4, §13, §17 T07–T09: turning an F2 selected offer or an F3 agreed price into ONE order at the saved terms,
 * through the producers' real services (BulkRequestService, NegotiationService).
 */
class BulkSourceOrderTest extends TestCase
{
    use OrderHelpers, RefreshDatabase;

    /** Tania's request for 500 kg, Karim's offer on his 800 kg lot at ৳42.50, selected. */
    private function award(): array
    {
        $tania = $this->buyer();
        $karim = $this->farmer();
        $lot = CropListing::factory()->for($karim, 'farmer')->create(['quantity' => '800', 'price_per_unit' => '40', 'unit_code' => 'kg']);
        $lot->deliveryOptions()->delete();
        $lot->deliveryOptions()->createMany([['method' => 'pickup'], ['method' => 'farmer_arranged']]);
        $service = app(BulkRequestService::class);
        [$request] = $service->post($tania, ['crop_name' => 'Potato', 'quantity' => '500', 'unit_code' => 'kg', 'wanted_grade' => null, 'target_price' => null,
            'public_area' => 'Motijheel, Dhaka', 'delivery_method' => 'farmer_arranged', 'needed_by' => Carbon::parse(CropListing::today())->addDays(10)->toDateString(), 'notes' => null], (string) Str::uuid());
        [$bid] = $service->submitBid($karim, $request, ['crop_listing_id' => $lot->id, 'unit_price' => '42.50',
            'available_on' => Carbon::parse(CropListing::today())->addDays(2)->toDateString(), 'note' => null], (string) Str::uuid());
        $service->accept($tania, $request->fresh(), $bid, $request->fresh()->version);

        return [$tania, $karim, $lot->fresh(), BulkRequestAward::findOrFail($request->id)];
    }

    /** An agreed F3 negotiation: 100 units at $price on $item. */
    private function agreement(CropListing|AgriculturalProduct $item, string $quantity, string $price): array
    {
        $buyer = $this->buyer();
        $service = app(NegotiationService::class);
        [$offer] = $service->open($buyer, $item, $quantity, $price, (string) Str::uuid());
        $service->respond(User::findOrFail($item->offerOwnerId()), $offer, 'accept', 1, (string) Str::uuid()); // the seller accepts

        return [$buyer, $offer->fresh()];
    }

    public function test_t07_an_f2_award_becomes_one_order_at_its_saved_terms_after_repricing(): void
    {
        [$tania, $karim, $lot, $award] = $this->award();
        $lot->forceFill(['price_per_unit' => '48'])->save(); // ordinary repricing after the selection

        $this->actingAs($tania)->get(route('bulk-requests.show', $award->bulk_request_id))->assertSee('Review order');
        [$review, $token] = $this->review($tania, ['award' => $award->bulk_request_id]);
        $review->assertSee('500 kg')->assertSee('42.50')->assertSee('21,250')->assertSee('Farmer can arrange delivery');
        $this->confirm($tania, $token)->assertSessionHasNoErrors();

        $order = Order::firstOrFail();
        $this->assertSame([Order::SOURCE_BULK_AWARD, $award->bulk_request_id, $karim->id, '21250.00', 'farmer_arranged', 'Motijheel, Dhaka'],
            [$order->source, $order->bulk_request_award_id, $order->seller_id, (string) $order->goods_subtotal, $order->delivery_method, $order->delivery_area]);
        $this->assertSame('42.50', (string) $order->items->first()->unit_price);
        $this->assertSame('300.000', $this->stock($lot));

        // The award now links to its order, and opening its review again goes to the same order.
        $this->actingAs($tania)->get(route('bulk-requests.show', $award->bulk_request_id))->assertSee('View order');
        $this->actingAs($tania)->get(route('checkout.show', ['award' => $award->bulk_request_id]))->assertRedirect(route('orders.show', $order));
        $this->actingAs($karim)->get(route('bulk-requests.show', $award->bulk_request_id))->assertSee(route('farmer.orders.show', $order), false);
    }

    public function test_t07_an_award_that_can_no_longer_be_met_changes_no_stock(): void
    {
        [$tania, , $lot, $award] = $this->award();
        $lot->deliveryOptions()->where('method', 'farmer_arranged')->delete();
        [$review, $token] = $this->review($tania, ['award' => $award->bulk_request_id]);
        $review->assertSee('no longer offers the agreed delivery');
        $this->assertNull($token);

        $lot->deliveryOptions()->create(['method' => 'farmer_arranged']);
        BulkRequest::whereKey($award->bulk_request_id)->toBase()->update(['needed_by' => Carbon::parse(CropListing::today())->subDay()->toDateString()]);
        [$review, $token] = $this->review($tania, ['award' => $award->bulk_request_id]);
        $review->assertSee('needed-by date');
        $this->assertNull($token);
        $this->assertSame(['800.000', 0], [$this->stock($lot), Order::count()]);

        // Someone else's award, or a request id that has no award: not found.
        $this->actingAs($this->buyer())->get(route('checkout.show', ['award' => $award->bulk_request_id]))->assertNotFound();
    }

    public function test_t08_f3_agreements_for_crops_and_supplies_convert_once_at_the_agreed_price(): void
    {
        $crop = CropListing::factory()->withBulk('50.000', '30.00')->create(['quantity' => '400', 'price_per_unit' => '40'])->fresh();
        [$tania, $deal] = $this->agreement($crop, '100', '35');
        $crop->fresh()->forceFill(['price_per_unit' => '44', 'bulk_min_unit_price' => '40'])->save(); // repriced after the agreement

        $this->actingAs($tania)->get(route('negotiations.show', $deal))->assertSee('Review order');
        [$review, $token] = $this->review($tania, ['agreement' => $deal->id]);
        $review->assertSee('3,500');
        $this->confirm($tania, $token);
        $order = Order::firstOrFail();
        $this->assertSame([Order::SOURCE_PRICE_OFFER, $deal->id, '35.00', '300.000'], [$order->source, $order->price_offer_id, (string) $order->items->first()->unit_price, $this->stock($crop)]);
        $this->actingAs($tania)->get(route('negotiations.show', $deal))->assertSee('Ordered as Order #'.$order->id);

        $supply = $this->supply(null, ['stock_quantity' => '60', 'bulk_min_quantity' => '10', 'bulk_min_unit_price' => '400']);
        [$nasrin, $supplyDeal] = $this->agreement($supply, '20', '420');
        [, $token] = $this->review($nasrin, ['agreement' => $supplyDeal->id]);
        $this->confirm($nasrin, $token);
        $this->assertSame(['8400.00', Order::CATALOG_SUPPLY, '40.000'], [(string) Order::latest('id')->first()->goods_subtotal, Order::latest('id')->first()->catalog, $this->stock($supply)]);
    }

    public function test_t08_only_the_buyers_own_agreed_sources_convert(): void
    {
        $crop = CropListing::factory()->withBulk('50.000', '30.00')->create(['quantity' => '400', 'price_per_unit' => '40'])->fresh();
        $pendingBuyer = $this->buyer();
        [$pending] = app(NegotiationService::class)->open($pendingBuyer, $crop, '100', '35', (string) Str::uuid());
        [$tania, $deal] = $this->agreement($crop, '100', '35');
        [, , , $award] = $this->award();

        $this->actingAs($pendingBuyer)->get(route('checkout.show', ['agreement' => $pending->id]))->assertNotFound(); // not agreed
        $this->actingAs($pendingBuyer)->get(route('checkout.show', ['agreement' => $deal->id]))->assertNotFound();   // not hers
        $this->actingAs($crop->farmer)->get(route('checkout.show', ['agreement' => $deal->id]))->assertNotFound();  // the seller
        // The same number as an award id belongs to a different source type: never mixed up.
        $this->actingAs($tania)->get(route('checkout.show', ['award' => $deal->id]))->assertNotFound();
        $this->actingAs($tania)->get(route('checkout.show', ['agreement' => $award->bulk_request_id]))->assertNotFound();
        $this->assertSame(0, Order::count());
        $this->assertSame(PriceOffer::STATUS_WAITING_SELLER, $pending->fresh()->status);
    }

    public function test_t09_a_converted_source_returns_its_order_even_after_cancellation(): void
    {
        $crop = CropListing::factory()->withBulk('50.000', '30.00')->create(['quantity' => '400', 'price_per_unit' => '40'])->fresh();
        [$tania, $deal] = $this->agreement($crop, '100', '35');
        [, $first] = $this->review($tania, ['agreement' => $deal->id]);
        [, $second] = $this->review($tania, ['agreement' => $deal->id]); // a second tab, its own token

        $this->confirm($tania, $first);
        $this->confirm($tania, $second)->assertRedirect(route('orders.show', Order::firstOrFail()));
        $this->assertSame([1, '300.000'], [Order::count(), $this->stock($crop)]);

        $order = Order::firstOrFail();
        $this->cancel($tania, $order)->assertSessionHasNoErrors();
        $this->assertSame('400.000', $this->stock($crop));
        // Cancelled: the agreement stays linked to that order and cannot be ordered a second time.
        $this->actingAs($tania)->get(route('checkout.show', ['agreement' => $deal->id]))->assertRedirect(route('orders.show', $order));
        $this->assertSame(1, Order::count());
    }
}
