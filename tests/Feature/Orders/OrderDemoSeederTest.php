<?php

namespace Tests\Feature\Orders;

use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\Order;
use App\Models\User;
use App\Services\CropListingPhotoService;
use App\Services\OrderService;
use Database\Seeders\OrderDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** F5 spec §17 T20 and §19: demo orders in every status, stock that adds up, safe to run again, never in production. */
class OrderDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(CropListingPhotoService::DISK);
        Storage::fake('local');
    }

    public function test_it_creates_every_status_and_the_stock_adds_up(): void
    {
        $this->seed(OrderDemoSeeder::class);

        $this->assertEqualsCanonicalizing(['placed', 'processing', 'cancelled', 'completed'], Order::pluck('status')->all());
        $tomato = CropListing::where('crop_name', 'Tomato — local (F5 demo)')->firstOrFail();
        $this->assertSame('185.000', (string) $tomato->quantity, '200 − 10 − 5 (the cancelled 3 kg came back)');
        $this->assertSame('4.000', (string) AgriculturalProduct::where('name', 'Gypsum fertilizer (F5 demo)')->value('stock_quantity'));
        $this->assertSame('12.500', (string) CropListing::where('crop_name', 'Potato — Diamant (12.5 kg lot)')->value('quantity'), 'the live lot is untouched');
    }

    public function test_running_twice_keeps_manual_changes(): void
    {
        $this->seed(OrderDemoSeeder::class);
        $tania = User::where('phone', '01700000006')->first();
        $placed = Order::where('status', 'placed')->firstOrFail();
        app(OrderService::class)->cancel($tania, $placed, $placed->version); // done by hand

        $this->seed(OrderDemoSeeder::class);

        $this->assertSame(4, Order::count());
        $this->assertSame('cancelled', $placed->fresh()->status);
        $this->assertSame('195.000', (string) CropListing::where('crop_name', 'Tomato — local (F5 demo)')->value('quantity'));
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->app->make(OrderDemoSeeder::class)->setContainer($this->app)->__invoke();

        $this->assertSame([0, 0], [Order::count(), User::count()]);
    }
}
