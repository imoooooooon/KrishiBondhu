<?php

namespace Tests\Feature\Delivery;

use App\Models\AgriculturalProduct;
use App\Models\BulkRequestAward;
use App\Models\CropListing;
use App\Models\DeliveryArrangement;
use App\Models\Order;
use App\Models\User;
use App\Services\BulkRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Feature\Orders\OrderHelpers;
use Tests\TestCase;

/**
 * F4 at checkout: the buyer chooses a delivery the seller accepts, sees every cost, and the order keeps exactly the
 * costs they confirmed. The rates are the ones in config/delivery.php when the plan was approved.
 */
class CheckoutDeliveryTest extends TestCase
{
    use OrderHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'delivery.base_kg' => '10', 'delivery.same_district' => ['base' => '80', 'per_kg' => '2'],
            'delivery.other_district' => ['base' => '150', 'per_kg' => '5'], 'delivery.third_party_extra' => '50',
            'delivery.packaging_per_kg' => '1', 'delivery.platform_percent' => '1',
        ]);
    }

    /** 50 kg at ৳40 in the buyer's cart, from a farmer in Bogura who accepts $methods. */
    private function cartWith(User $buyer, array $methods, array $overrides = [], ?User $farmer = null): CropListing
    {
        $crop = $this->crop($farmer, $overrides + ['quantity' => '200', 'district' => 'Bogura']);
        $this->offer($crop, $methods);
        $this->addToCart($buyer, $crop, '50')->assertSessionHasNoErrors();

        return $crop;
    }

    private function offer(CropListing|AgriculturalProduct $item, array $methods): void
    {
        $item->deliveryOptions()->delete();
        $item->deliveryOptions()->createMany(array_map(fn ($method) => ['method' => $method], $methods));
    }

    private function choose(User $buyer, CropListing $crop, mixed $method, mixed $district = null): array
    {
        return $this->review($buyer, array_filter(['seller' => $crop->farmer_id, 'catalog' => 'crop', 'delivery' => $method, 'district' => $district]));
    }

    public function test_the_buyer_must_choose_before_confirming_and_sees_every_cost(): void
    {
        $tania = $this->buyer();
        $crop = $this->cartWith($tania, ['pickup', 'farmer_arranged']);

        // Nothing chosen: the goods price, the two accepted types, no total and no Confirm button.
        [$page, $token] = $this->choose($tania, $crop, null);
        $page->assertOk()->assertSee('The farmer delivers it')->assertSee('I will collect it myself')
            ->assertDontSee('A courier delivers it')->assertDontSee('Platform charge')->assertDontSee('Confirm order');
        $this->assertNull($token);

        // Delivery without a district: still not enough.
        [$page, $token] = $this->choose($tania, $crop, 'farmer_arranged');
        $page->assertSee('Choose your district to see the delivery cost.');
        $this->assertNull($token);

        // 2000 goods + (150 + 40 x 5) delivery + 50 packaging + 20 platform.
        [$page, $token] = $this->choose($tania, $crop, 'farmer_arranged', 'Dhaka');
        $page->assertSeeInOrder(['2,000.00', 'another district', '350.00', '50.00', '20.00', 'Total', '2,420.00', 'Confirm order']);

        $this->confirm($tania, $token)->assertSessionHasNoErrors();
        $saved = Order::firstOrFail()->deliveryArrangement;
        $this->assertSame(['farmer_arranged', 'Bogura', 'Dhaka', '50.000', '350.00', '50.00', '20.00', '2420.00'],
            [$saved->method, $saved->seller_district, $saved->buyer_district, $saved->weight_kg, $saved->delivery_charge, $saved->packaging_charge, $saved->platform_charge, $saved->total]);
        $this->assertSame('2000.00', Order::first()->goods_subtotal, 'the goods price itself is unchanged');
    }

    public function test_the_same_district_is_cheaper_and_pickup_has_no_delivery_charge(): void
    {
        $tania = $this->buyer();
        $crop = $this->cartWith($tania, ['pickup', 'farmer_arranged', 'third_party']);

        $this->choose($tania, $crop, 'farmer_arranged', 'Bogura')[0]->assertSee('inside Bogura')->assertSee('2,230.00'); // 80 + 40 x 2
        $this->choose($tania, $crop, 'third_party', 'Bogura')[0]->assertSee('2,280.00'); // + 50

        // A district sent along with pickup changes nothing and is not saved.
        [$page, $token] = $this->choose($tania, $crop, 'pickup', 'Dhaka');
        $page->assertSee('2,070.00');
        $this->confirm($tania, $token);
        $saved = DeliveryArrangement::firstOrFail();
        $this->assertSame(['pickup', null, '0.00', '2070.00'], [$saved->method, $saved->buyer_district, $saved->delivery_charge, $saved->total]);
    }

    public function test_a_type_the_farmer_does_not_accept_or_a_made_up_value_counts_as_not_chosen(): void
    {
        $tania = $this->buyer();
        $crop = $this->cartWith($tania, ['pickup', 'farmer_arranged']);

        foreach ([['third_party', 'Dhaka'], ['free', 'Dhaka'], ['farmer_arranged', 'Atlantis'], [['x'], ['y']]] as [$method, $district]) {
            [$page, $token] = $this->choose($tania, $crop, $method, $district);
            $page->assertOk();
            $this->assertNull($token);
        }
    }

    public function test_one_order_is_one_delivery_so_only_types_every_item_accepts_are_offered(): void
    {
        $tania = $this->buyer();
        $karim = $this->farmer();
        $potato = $this->cartWith($tania, ['pickup', 'farmer_arranged'], [], $karim);
        $onion = $this->cartWith($tania, ['farmer_arranged', 'third_party'], ['crop_name' => 'Onion'], $karim);

        $this->choose($tania, $potato, null)[0]->assertDontSee('I will collect it myself')->assertDontSee('A courier delivers it');
        // Both items together: 100 kg, 4000 goods, 150 + 90 x 5.
        $this->choose($tania, $potato, 'farmer_arranged', 'Dhaka')[0]->assertSee('600.00')->assertSee('4,740.00');

        $this->offer($onion, ['third_party']);
        [$page, $token] = $this->choose($tania, $potato, 'farmer_arranged', 'Dhaka');
        $page->assertSee('no delivery type in common');
        $this->assertNull($token);
    }

    public function test_the_page_says_when_nobody_can_deliver_the_order(): void
    {
        $tania = $this->buyer();
        $karim = $this->farmer();
        $one = 'This farmer does not offer delivery for this crop.';
        $several = 'These items cannot be delivered together.';

        $potato = $this->cartWith($tania, ['pickup', 'farmer_arranged'], [], $karim);
        $this->choose($tania, $potato, null)[0]->assertDontSee($one)->assertDontSee($several);
        foreach ([['pickup', 'buyer_arranged'], ['pickup']] as $methods) {
            $this->offer($potato, $methods);
            $this->choose($tania, $potato, null)[0]->assertSee($one)->assertDontSee($several);
        }

        // Two items: the onion could be delivered alone, but not together with the potato.
        $this->cartWith($tania, ['pickup', 'farmer_arranged'], ['crop_name' => 'Onion'], $karim);
        $this->choose($tania, $potato, null)[0]->assertSee($several)->assertDontSee($one);

        $supply = $this->supply();
        $this->offer($supply, ['pickup']);
        $this->addToCart($tania, $supply, '1');
        $this->review($tania, ['seller' => $supply->seller_id, 'catalog' => 'supply'])[0]->assertSee('This seller does not offer delivery for this item.');
    }

    public function test_an_old_item_without_a_district_uses_the_other_district_rate_and_says_so(): void
    {
        $tania = $this->buyer();
        $crop = $this->cartWith($tania, ['farmer_arranged'], ['district' => null]);

        $this->choose($tania, $crop, null, 'Bogura')[0]->assertSee('no single seller district')->assertSee('2,420.00');
    }

    public function test_a_cost_that_changed_after_the_review_needs_a_new_review(): void
    {
        $tania = $this->buyer();
        $crop = $this->cartWith($tania, ['pickup', 'farmer_arranged']);
        $changes = [
            'the rate' => fn () => config(['delivery.other_district.per_kg' => '6']),
            'the farmer’s district' => fn () => $crop->fresh()->forceFill(['district' => 'Dhaka'])->save(),
            'the accepted types' => fn () => $this->offer($crop, ['pickup']),
        ];

        foreach ($changes as $what => $change) {
            [, $token] = $this->choose($tania, $crop, 'farmer_arranged', 'Dhaka');
            $this->assertNotNull($token, $what);
            $change();
            $this->confirm($tania, $token)->assertSessionHas('checkout_problems', fn ($p) => str_contains($p[0], 'delivery options or costs changed'));
            $this->assertSame([0, '200.000'], [Order::count(), $this->stock($crop)], $what);
        }
    }

    public function test_a_later_rate_change_never_changes_a_confirmed_order(): void
    {
        $tania = $this->buyer();
        $crop = $this->cartWith($tania, ['farmer_arranged']);
        [, $token] = $this->choose($tania, $crop, null, 'Dhaka');
        $this->confirm($tania, $token);

        config(['delivery.other_district.base' => '999', 'delivery.platform_percent' => '50']);

        $this->assertSame('2420.00', Order::firstOrFail()->deliveryArrangement->total);
    }

    public function test_a_supply_order_counts_a_bag_as_50_kg(): void
    {
        $tania = $this->buyer();
        $supply = $this->supply(null, ['district' => 'Bogura']); // ৳450 a bag
        $this->offer($supply, ['seller_arranged']);
        $this->addToCart($tania, $supply, '2');

        // 900 goods + (80 + 90 x 2) + 100 packaging + 9.
        $this->review($tania, ['seller' => $supply->seller_id, 'catalog' => 'supply', 'district' => 'Bogura'])[0]
            ->assertSee('The seller delivers it')->assertSee('about 100 kg')->assertSee('260.00')->assertSee('1,269.00');
    }

    public function test_a_bulk_award_keeps_its_agreed_delivery_and_reads_the_district_from_its_area(): void
    {
        $tania = $this->buyer();
        $lot = $this->crop(null, ['quantity' => '800', 'district' => 'Bogura']);
        $this->offer($lot, ['pickup', 'farmer_arranged']);
        $day = fn (int $n) => Carbon::parse(CropListing::today())->addDays($n)->toDateString();
        $service = app(BulkRequestService::class);
        $award = function (string $area) use ($service, $tania, $lot, $day): BulkRequestAward {
            [$request] = $service->post($tania, ['crop_name' => 'Potato', 'quantity' => '100', 'unit_code' => 'kg', 'wanted_grade' => null, 'target_price' => null,
                'public_area' => $area, 'delivery_method' => 'farmer_arranged', 'needed_by' => $day(10), 'notes' => null], (string) Str::uuid());
            [$bid] = $service->submitBid($lot->farmer, $request, ['crop_listing_id' => $lot->id, 'unit_price' => '40', 'available_on' => $day(2), 'note' => null], (string) Str::uuid());
            $service->accept($tania, $request->fresh(), $bid, $request->fresh()->version);

            return BulkRequestAward::findOrFail($request->id);
        };

        // 4000 goods + (150 + 90 x 5) + 100 + 40. Neither the type nor the agreed district can be changed here.
        $known = $award('Motijheel, Dhaka');
        [$page, $token] = $this->review($tania, ['award' => $known->bulk_request_id, 'delivery' => 'pickup', 'district' => 'Bogura']);
        $page->assertSee('4,740.00')->assertDontSee('How will you get the goods?');
        $this->confirm($tania, $token)->assertSessionHasNoErrors();
        $this->assertSame(['farmer_arranged', 'Dhaka'], array_values(Order::firstOrFail()->deliveryArrangement->only(['method', 'buyer_district'])));

        // An area that names no district: the buyer adds it.
        $unknown = $award('Near the old bridge');
        $this->assertNull($this->review($tania, ['award' => $unknown->bulk_request_id])[1]);
        $this->assertNotNull($this->review($tania, ['award' => $unknown->bulk_request_id, 'district' => 'Dhaka'])[1]);
    }
}
