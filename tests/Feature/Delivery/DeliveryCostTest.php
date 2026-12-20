<?php

namespace Tests\Feature\Delivery;

use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Services\DeliveryCostService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** F4: the costs of an order. Every expected amount below was worked out by hand from the rates in setUp(). */
class DeliveryCostTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Fixed here, so changing the real rates in config/delivery.php does not break these tests.
        config([
            'delivery.base_kg' => '10',
            'delivery.same_district' => ['base' => '80', 'per_kg' => '2'],
            'delivery.other_district' => ['base' => '150', 'per_kg' => '5'],
            'delivery.third_party_extra' => '50',
            'delivery.packaging_per_kg' => '1',
            'delivery.platform_percent' => '1',
        ]);
    }

    /** goods, kg, method, same district, then delivery, packaging, platform, total */
    public static function orders(): array
    {
        return [
            'another district: 150 + 40 x 5' => ['2000.00', '50', 'farmer_arranged', false, '350.00', '50.00', '20.00', '2420.00'],
            'same district: 80 + 40 x 2' => ['2000.00', '50', 'farmer_arranged', true, '160.00', '50.00', '20.00', '2230.00'],
            'a farm-supply seller pays the same rate' => ['2000.00', '50', 'seller_arranged', false, '350.00', '50.00', '20.00', '2420.00'],
            'exactly 10 kg is still the base' => ['400.00', '10', 'farmer_arranged', true, '80.00', '10.00', '4.00', '494.00'],
            'less than 10 kg is the base too' => ['100.00', '2.5', 'farmer_arranged', true, '80.00', '2.50', '1.00', '183.50'],
            'half a kilogram above 10 kg' => ['420.00', '10.5', 'farmer_arranged', true, '81.00', '10.50', '4.20', '515.70'],
            'third party, light' => ['100.00', '5', 'third_party', true, '130.00', '5.00', '1.00', '236.00'],
            'third party, heavy, another district' => ['2000.00', '50', 'third_party', false, '400.00', '50.00', '20.00', '2470.00'],
            'pickup: no delivery charge' => ['2000.00', '50', 'pickup', false, '0.00', '50.00', '20.00', '2070.00'],
            'buyer arranges: no delivery charge' => ['2000.00', '50', 'buyer_arranged', true, '0.00', '50.00', '20.00', '2070.00'],
            'platform charge 0.505 rounds up' => ['50.50', '1', 'pickup', true, '0.00', '1.00', '0.51', '52.01'],
            'platform charge 0.3333 rounds down' => ['33.33', '0.5', 'pickup', true, '0.00', '0.50', '0.33', '34.16'],
            'a very large order stays exact' => ['9999999.99', '1000000', 'farmer_arranged', false, '5000100.00', '1000000.00', '100000.00', '16100099.99'],
        ];
    }

    #[DataProvider('orders')]
    public function test_costs_are_calculated_from_the_rates(string $goods, string $kg, string $method, bool $same, string $delivery, string $packaging, string $platform, string $total): void
    {
        $this->assertSame(
            ['delivery' => $delivery, 'packaging' => $packaging, 'platform' => $platform, 'total' => $total],
            (new DeliveryCostService)->costs($goods, $kg, $method, $same),
        );
    }

    public function test_changing_a_rate_changes_the_costs(): void
    {
        config(['delivery.same_district.base' => '100', 'delivery.platform_percent' => '2.5']);

        $costs = (new DeliveryCostService)->costs('1000.00', '10', 'farmer_arranged', true);

        $this->assertSame(['100.00', '25.00', '1135.00'], [$costs['delivery'], $costs['platform'], $costs['total']]);
    }

    public function test_the_weight_adds_up_every_line_in_kilograms(): void
    {
        $weight = (new DeliveryCostService)->weightKg([
            ['quantity' => '12.500', 'unit_code' => 'kg'],
            ['quantity' => '0.25', 'unit_code' => 'tonne'],
            ['quantity' => '2', 'unit_code' => 'bag'],
            ['quantity' => '3', 'unit_code' => 'piece'],
        ]);

        $this->assertSame('365.5', $weight, '12.5 + 250 + 2 x 50 + 3 x 1');
    }

    public function test_every_unit_a_seller_can_choose_has_a_weight(): void
    {
        $units = array_unique([...CropListing::UNITS, ...AgriculturalProduct::UNITS]);

        $this->assertSame([], array_diff($units, array_keys(config('delivery.unit_kg'))));
    }
}
