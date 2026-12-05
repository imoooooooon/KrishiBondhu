<?php

namespace Tests\Feature\Negotiations;

use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\PriceOffer;
use App\Models\PriceOfferEvent;
use App\Models\User;
use App\Services\CropListingPhotoService;
use App\Services\NegotiationService;
use Database\Seeders\AgriculturalProductDemoSeeder;
use Database\Seeders\NegotiationDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** F3 spec §17 T19 and §19: the demo data shows every state, survives a re-run and manual replies, and never runs in production. */
class NegotiationDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(CropListingPhotoService::DISK);
        Storage::fake('local');

        // No F1 demo photos exist in the test database, so the seeder downloads one: answer with a real small JPEG.
        $image = imagecreatetruecolor(64, 40);
        ob_start();
        imagejpeg($image);
        Http::fake(['images.unsplash.com/*' => Http::response(ob_get_clean(), 200, ['Content-Type' => 'image/jpeg'])]);
    }

    public function test_it_creates_the_walkthrough_lot_and_every_inbox_state(): void
    {
        $this->seed(AgriculturalProductDemoSeeder::class);
        $this->seed(NegotiationDemoSeeder::class);

        $karim = User::where('phone', '01700000001')->first();
        $tania = User::where('phone', '01700000006')->first();
        $lot = CropListing::where('farmer_id', $karim->id)->where('crop_name', 'Potato — Cardinal (red)')->firstOrFail();
        $this->assertSame(['40.00', '50.000', '32.00'], [$lot->price_per_unit, $lot->bulk_min_quantity, $lot->bulk_min_unit_price]);
        $this->assertTrue($lot->bulkAvailableNow());

        $this->assertEqualsCanonicalizing([PriceOffer::STATUS_WAITING_BUYER, PriceOffer::STATUS_AGREED, PriceOffer::STATUS_WAITING_SELLER],
            PriceOffer::pluck('status')->all());
        $this->assertSame(1, PriceOffer::where('agricultural_product_id', '!=', null)->count(), 'one farmer buys a farm supply');
        $this->assertSame('38.00', PriceOffer::where('status', 'agreed')->value('agreed_unit_price'));

        // The live pair (Tania and Karim's red potato) is left fresh for the walkthrough, and Tania has a turn waiting.
        $this->assertNull(PriceOffer::openFor($tania, $lot));
        $this->actingAs($tania)->get(route('negotiations.index', ['filter' => 'your-turn']))->assertSee('Red onion — Taherpuri');
        $this->actingAs($tania)->get(route('marketplace.show', $lot))->assertSee('Send bulk offer')->assertDontSee('32.00');
    }

    public function test_running_twice_adds_nothing_and_keeps_manual_replies(): void
    {
        $this->seed(AgriculturalProductDemoSeeder::class);
        $this->seed(NegotiationDemoSeeder::class);
        $counts = [PriceOffer::count(), PriceOfferEvent::count(), CropListing::count(), AgriculturalProduct::count()];

        // Tania answers Salma's counter by hand; Karim edits his private minimum.
        $tania = User::where('phone', '01700000006')->first();
        $onion = PriceOffer::where('buyer_id', $tania->id)->firstOrFail();
        app(NegotiationService::class)->respond($tania, $onion, 'accept', $onion->version, (string) Str::uuid());
        $lot = CropListing::where('crop_name', 'Potato — Cardinal (red)')->firstOrFail();
        $lot->forceFill(['bulk_min_unit_price' => '33'])->save();

        $this->seed(NegotiationDemoSeeder::class);

        $this->assertSame([$counts[0], $counts[1] + 1, $counts[2], $counts[3]], [PriceOffer::count(), PriceOfferEvent::count(), CropListing::count(), AgriculturalProduct::count()]);
        $this->assertSame(PriceOffer::STATUS_AGREED, $onion->fresh()->status);
        $this->assertSame('33.00', $lot->fresh()->bulk_min_unit_price);
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->app->make(NegotiationDemoSeeder::class)->setContainer($this->app)->__invoke();

        $this->assertSame(0, PriceOffer::count());
        $this->assertSame(0, User::count());
    }
}
