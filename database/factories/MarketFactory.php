<?php

namespace Database\Factories;

use App\Models\Market;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test markets. The real initial markets come from the markets migration; this makes extra ones with unique names.
 * They are placed near Mahasthan, Bogura (F12); use at() for an exact spot or withoutLocation() for none.
 *
 * @extends Factory<Market>
 */
class MarketFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Test Hat '.fake()->unique()->numberBetween(1, 99999);

        return [
            'name' => $name,
            'name_bn' => 'পরীক্ষা হাট '.fake()->unique()->numberBetween(1, 99999),
            'upazila' => 'Shibganj',
            'district' => 'Bogura',
            'latitude' => fake()->randomFloat(6, 24.90, 25.00),
            'longitude' => fake()->randomFloat(6, 89.30, 89.40),
        ];
    }

    public function at(float $latitude, float $longitude): static
    {
        return $this->state(['latitude' => $latitude, 'longitude' => $longitude]);
    }

    public function withoutLocation(): static
    {
        return $this->state(['latitude' => null, 'longitude' => null]);
    }
}
