<?php

namespace Database\Factories;

use App\Models\Market;
use App\Models\MarketPrice;
use App\Models\Role;
use App\Models\SpecialProduct;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Test special products. Default: a big hilsa seen today at a new test market, by a new contributor, no photo.
 *
 * Example: SpecialProduct::factory()->for($contributor, 'contributor')->seenDaysAgo(2)->create();
 *
 * @extends Factory<SpecialProduct>
 */
class SpecialProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'market_id' => Market::factory(),
            'contributor_id' => User::factory()->withRoles(Role::PRICE_CONTRIBUTOR),
            'title' => 'Huge hilsa at the ghat today',
            'product_name' => 'Hilsa, 3 kg',
            'item_code' => 'fish_hilsa',
            'unit_price' => '4500.00',
            'unit' => 'kg',
            'seen_on' => MarketPrice::today(),
            'story' => null,
            'submission_token' => (string) Str::uuid(),
            'version' => 1,
        ];
    }

    public function seenDaysAgo(int $days): static
    {
        return $this->state(['seen_on' => now(MarketPrice::TIMEZONE)->subDays($days)->toDateString()]);
    }
}
