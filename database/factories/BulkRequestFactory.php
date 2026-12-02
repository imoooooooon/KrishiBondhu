<?php

namespace Database\Factories;

use App\Models\BulkRequest;
use App\Models\CropListing;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Test bulk requests (F2). Default: an open request for 500 kg of potatoes, any sorting, farmer-arranged delivery,
 * needed in 10 days. Example: BulkRequest::factory()->for($buyer, 'buyer')->create(['wanted_grade' => 'sorted']);
 *
 * @extends Factory<BulkRequest>
 */
class BulkRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'buyer_id' => User::factory()->withRoles(Role::BUYER),
            'crop_name' => 'Potato',
            'quantity' => '500.000',
            'unit_code' => 'kg',
            'wanted_grade' => null,
            'target_price' => null,
            'public_area' => 'Motijheel, Dhaka',
            'delivery_method' => 'farmer_arranged',
            'needed_by' => Carbon::parse(CropListing::today())->addDays(10)->toDateString(),
            'notes' => null,
            'status' => BulkRequest::STATUS_OPEN,
            'closed_at' => null,
            'version' => 1,
            'submission_token' => (string) Str::uuid(),
        ];
    }

    public function closed(): static
    {
        return $this->state(['status' => BulkRequest::STATUS_CLOSED, 'closed_at' => now()]);
    }

    /** Stored as open, but its needed-by date was yesterday in Bangladesh. */
    public function expired(): static
    {
        return $this->state(['needed_by' => Carbon::parse(CropListing::today())->subDay()->toDateString()]);
    }
}
