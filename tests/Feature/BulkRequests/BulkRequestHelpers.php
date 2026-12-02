<?php

namespace Tests\Feature\BulkRequests;

use App\Models\Bid;
use App\Models\BulkRequest;
use App\Models\CropListing;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Shared test data for the F2 tests: accounts, crop lots that can fill a request, and valid forms. */
trait BulkRequestHelpers
{
    protected function farmer(): User
    {
        return User::factory()->withRoles(Role::FARMER)->create();
    }

    protected function buyer(): User
    {
        return User::factory()->withRoles(Role::BUYER)->create();
    }

    protected function daysFromToday(int $days): string
    {
        return Carbon::parse(CropListing::today())->addDays($days)->toDateString();
    }

    /** A published lot of $farmer: 800 kg sorted potato at ৳40/kg, pickup or farmer-arranged delivery. */
    protected function lot(User $farmer, array $overrides = [], array $delivery = ['pickup', 'farmer_arranged']): CropListing
    {
        $listing = CropListing::factory()->for($farmer, 'farmer')->create(array_merge([
            'crop_name' => 'Potato — Diamant',
            'quantity' => '800.000',
            'unit_code' => 'kg',
            'price_per_unit' => '40.00',
            'quality_grade' => 'sorted',
            'public_area' => 'Sherpur, Bogura',
        ], $overrides));
        $listing->deliveryOptions()->delete();
        $listing->deliveryOptions()->createMany(array_map(fn ($method) => ['method' => $method], $delivery));

        return $listing->fresh();
    }

    /** An open request of $buyer: 500 kg potato, farmer-arranged delivery, needed in 10 days. */
    protected function openRequest(?User $buyer = null, array $overrides = []): BulkRequest
    {
        return BulkRequest::factory()->for($buyer ?? $this->buyer(), 'buyer')->create($overrides)->fresh();
    }

    /** @return array<string, mixed> a complete, valid "Post a bulk request" form */
    protected function requestForm(array $overrides = []): array
    {
        return array_merge([
            'submission_token' => (string) Str::uuid(),
            'crop_name' => 'Potato',
            'quantity' => '500',
            'unit_code' => 'kg',
            'wanted_grade' => 'sorted',
            'target_price' => '45',
            'public_area' => 'Motijheel, Dhaka',
            'delivery_method' => 'farmer_arranged',
            'needed_by' => $this->daysFromToday(10),
            'notes' => 'Medium size, 50 kg bags.',
        ], $overrides);
    }

    /** @return array<string, mixed> a valid offer form for $listing */
    protected function bidForm(CropListing $listing, array $overrides = []): array
    {
        return array_merge([
            'submission_token' => (string) Str::uuid(),
            'crop_listing_id' => $listing->id,
            'unit_price' => '42.50',
            'available_on' => $this->daysFromToday(3),
            'note' => 'Packed in 50 kg bags.',
        ], $overrides);
    }

    /** An offer stored directly (as the service would store it). */
    protected function offer(BulkRequest $request, CropListing $listing, string $price = '42.50'): Bid
    {
        $bid = Bid::factory()->forLot($request, $listing)->create(['unit_price' => $price]);
        $request->increment('version');

        return $bid;
    }

    /** @return array{version: int, confirm: string} */
    protected function decision(BulkRequest $request): array
    {
        return ['version' => $request->fresh()->version, 'confirm' => '1'];
    }
}
