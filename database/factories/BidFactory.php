<?php

namespace Database\Factories;

use App\Models\Bid;
use App\Models\BulkRequest;
use App\Models\CropListing;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Test offers (F2). Use forLot() so the offer points at a real crop listing of the same farmer, as the service does:
 *     Bid::factory()->forLot($request, $listing)->create(['unit_price' => '42.50']);
 *
 * @extends Factory<Bid>
 */
class BidFactory extends Factory
{
    public function definition(): array
    {
        return [
            'unit_price' => '40.00',
            'available_on' => Carbon::parse(CropListing::today())->addDays(2)->toDateString(),
            'note' => null,
            'listing_version' => 1,
            'offered_crop_name' => 'Potato',
            'submission_token' => (string) Str::uuid(),
        ];
    }

    /** The offer on $request, made with $listing (by the listing's farmer), copying what the service copies. */
    public function forLot(BulkRequest $request, CropListing $listing): static
    {
        return $this->state([
            'bulk_request_id' => $request->id,
            'farmer_id' => $listing->farmer_id,
            'crop_listing_id' => $listing->id,
            'listing_version' => $listing->version,
            'offered_crop_name' => $listing->crop_name,
        ]);
    }
}
