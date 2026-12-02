<?php

namespace Tests\Feature\BulkRequests;

use App\Models\Bid;
use App\Models\BulkRequest;
use App\Models\BulkRequestAward;
use App\Models\CropListing;
use App\Models\User;
use App\Services\CropListingPhotoService;
use Database\Seeders\BulkRequestDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** F2 spec §17 T20: the demo data is complete, safe to run twice, keeps manual records and never runs in production. */
class BulkRequestDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(CropListingPhotoService::DISK);

        // No F1 demo photos exist in the test database, so the seeder downloads them: answer with a real small JPEG.
        $image = imagecreatetruecolor(64, 40);
        ob_start();
        imagejpeg($image);
        Http::fake(['images.unsplash.com/*' => Http::response(ob_get_clean(), 200, ['Content-Type' => 'image/jpeg'])]);
    }

    public function test_it_creates_the_walkthrough_and_every_state(): void
    {
        $this->seed(BulkRequestDemoSeeder::class);

        $states = BulkRequest::all()->map->effectiveStatus()->countBy()->all();
        $this->assertEquals(['open' => 2, 'awarded' => 1, 'closed' => 1, 'expired' => 1], $states);
        $this->assertSame(6, Bid::count());
        $this->assertSame(1, BulkRequestAward::count());

        // The search example from the spec finds exactly Karim's and Salma's lots.
        $found = $this->get(route('marketplace.index', ['q' => 'Potato', 'area' => 'Bogura', 'quality' => 'sorted', 'unit' => 'kg', 'max_price' => '45']))
            ->viewData('listings')->pluck('crop_name')->sort()->values()->all();
        $this->assertSame(['Potato — Cardinal (red, sorted)', 'Potato — Diamant (sorted)'], $found);

        // Tania's walkthrough: open, Karim at ৳42.50, and Salma can still send her offer.
        $tania = User::where('phone', '01700000006')->sole();
        $salma = User::where('phone', '01700000002')->sole();
        $walkthrough = BulkRequest::query()->ownedBy($tania)->where('wanted_grade', 'sorted')->where('quantity', '500')->sole();
        $this->assertTrue($walkthrough->isAcceptingOffers());
        $this->assertSame(['42.50'], $walkthrough->bids()->pluck('unit_price')->map(fn ($p) => (string) $p)->all());
        $this->actingAs($salma)->get(route('bulk-requests.show', $walkthrough))->assertSee('Send your offer')->assertSee('Potato — Cardinal');
    }

    public function test_running_twice_adds_nothing_and_keeps_manual_records(): void
    {
        $this->seed(BulkRequestDemoSeeder::class);
        $tania = User::where('phone', '01700000006')->sole();
        $manual = BulkRequest::factory()->for($tania, 'buyer')->create(['crop_name' => 'My own manual request']);
        $counts = [BulkRequest::count(), Bid::count(), BulkRequestAward::count(), CropListing::count()];

        $this->seed(BulkRequestDemoSeeder::class);

        $this->assertSame($counts, [BulkRequest::count(), Bid::count(), BulkRequestAward::count(), CropListing::count()]);
        $this->assertSame('My own manual request', $manual->fresh()->crop_name);
    }

    public function test_a_fresh_walkthrough_is_added_when_the_old_one_has_ended_and_the_old_decision_is_kept(): void
    {
        $this->seed(BulkRequestDemoSeeder::class);
        $before = BulkRequest::count();

        $this->travelTo(Carbon::now()->addDays(12)); // past the walkthrough's needed-by date
        $this->seed(BulkRequestDemoSeeder::class);

        $this->assertSame($before + 1, BulkRequest::count());
        $this->assertSame(1, BulkRequestAward::count(), 'earlier decisions are not touched');
        $newest = BulkRequest::query()->latest('id')->first();
        $this->assertTrue($newest->isAcceptingOffers());
        $this->assertSame(1, $newest->bids()->count());
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        // Called directly: "db:seed" itself would first ask for confirmation in production.
        $this->app->make(BulkRequestDemoSeeder::class)->setContainer($this->app)->__invoke();

        $this->assertSame(0, BulkRequest::count());
        $this->assertSame(0, User::count());
    }
}
