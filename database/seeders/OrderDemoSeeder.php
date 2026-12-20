<?php

namespace Database\Seeders;

use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\CropListingPhoto;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Services\AgriculturalProductService;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\CropListingPhotoService;
use App\Services\CropListingService;
use App\Services\OrderService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Demo data for F5 (cart, orders and stock), for development and the viva only. DELETE BEFORE RELEASE.
 *     php artisan db:seed --class=OrderDemoSeeder      (also run by DemoSeeder, after F1, F2, F3 and F25)
 * Spec: docs/features/F5-cart-order-and-stock-management.md §19–20. Accounts: docs/demo-assets.md (password "password").
 *
 * 1. Live walkthrough (left for you): Karim's "Potato — Diamant (12.5 kg lot)", 12.500 kg at ৳40/kg. Tania adds
 *    2.5 kg, reviews ৳100.00, confirms (10 kg left), cancels (12.5 kg again).
 * 2. Live supply walkthrough: Mitu's "Gypsum fertilizer (F5 demo)", 4 bags left: Nasrin can buy exactly the last 4.
 * 3. Seeded orders, so every status is visible at once (all on Salma's "Tomato — local (F5 demo)", 200 kg at ৳45):
 *    Tania: 10 kg placed (Salma's "Start processing" is waiting), 5 kg processing (cannot be cancelled), 3 kg cancelled.
 *    Nasrin: 1 bag of gypsum, completed.
 * 4. Bulk sources to convert by hand: the F2 award "Offer selected (Tania chose Hamid)" and the F3 agreement
 *    Nasrin ↔ Karim (red potato) both have a "Review order" button.
 *
 * Everything goes through CartService, CheckoutService and OrderService, so the stock adds up exactly like a real
 * purchase. Fixtures have fixed tokens ("f5de0000-…"): a second run finds them and changes nothing, so a cancellation
 * or a step you make by hand is never undone and the stock is never "reset".
 */
class OrderDemoSeeder extends Seeder
{
    use DemoAccounts;

    private const TOKEN_PREFIX = 'f5de0000-0000-4000-8000-';

    private ?string $photoFile = null;

    public function run(CropListingService $listings, AgriculturalProductService $products, CartService $carts, CheckoutService $checkout, OrderService $orders): void
    {
        if ($this->refuseInProduction()) {
            return;
        }

        $karim = $this->demoUser('01700000001', 'Karim Mia (demo farmer)', [Role::FARMER]);
        $salma = $this->demoUser('01700000002', 'Salma Khatun (demo farmer and worker)', [Role::FARMER, Role::WORKER]);
        $nasrin = $this->demoUser('01700000005', 'Nasrin Akter (demo farmer)', [Role::FARMER, Role::BUYER]);
        $tania = $this->demoUser('01700000006', 'Tania Rahman (demo buyer)', [Role::BUYER]);
        $mitu = $this->demoUser('01700000013', 'Mitu Agro Store (demo seller)', [Role::SELLER]);

        $today = Carbon::parse(CropListing::today());
        try {
            $potato = $this->crop($listings, $karim, 1, [
                'crop_name' => 'Potato — Diamant (12.5 kg lot)', 'quality_grade' => 'unspecified', 'quantity' => '12.5', 'unit_code' => 'kg',
                'price_per_unit' => '40', 'harvest_date' => $today->copy()->subDays(3)->toDateString(), 'district' => 'Joypurhat', 'public_area' => 'Kalai, Joypurhat',
                'quality_description' => 'A small lot of medium Diamant potatoes, dry and clean.', 'delivery_notes' => null,
            ]);
            $tomato = $this->crop($listings, $salma, 2, [
                'crop_name' => 'Tomato — local (F5 demo)', 'quality_grade' => 'mixed', 'quantity' => '200', 'unit_code' => 'kg',
                'price_per_unit' => '45', 'harvest_date' => $today->copy()->subDays(2)->toDateString(), 'district' => 'Bogura', 'public_area' => 'Shibganj, Bogura',
                'quality_description' => 'Firm red tomatoes, mixed sizes, packed in crates.', 'delivery_notes' => null,
            ]);
            $gypsum = $this->product($products, $mitu, 3);
        } finally {
            if ($this->photoFile) {
                @unlink($this->photoFile);
            }
        }

        $placed = $this->order($carts, $checkout, $tania, $tomato, '10', 11);
        $processing = $this->order($carts, $checkout, $tania, $tomato, '5', 12, fn (Order $o) => $orders->advance($salma, $o, Order::CATALOG_CROP, Order::STATUS_PROCESSING, $o->version));
        $cancelled = $this->order($carts, $checkout, $tania, $tomato, '3', 13, fn (Order $o) => $orders->cancel($tania, $o, $o->version));
        $completed = $this->order($carts, $checkout, $nasrin, $gypsum, '1', 14, function (Order $o) use ($orders, $mitu) {
            $o = $orders->advance($mitu, $o, Order::CATALOG_SUPPLY, Order::STATUS_PROCESSING, $o->version);
            $orders->advance($mitu, $o, Order::CATALOG_SUPPLY, Order::STATUS_COMPLETED, $o->version);
        });

        $this->command?->info('F5 demo (cart, orders and stock):');
        if ($potato) {
            $this->command?->line('  Live walkthrough: Tania 01700000006 opens '.route('marketplace.show', $potato).' ('.CropListing::trimDecimal((string) $potato->fresh()->quantity).' kg now) and adds 2.5 kg.');
        }
        if ($gypsum) {
            $this->command?->line('  Supply walkthrough: Nasrin 01700000005 opens '.route('shop.show', $gypsum).' ('.CropListing::trimDecimal((string) $gypsum->fresh()->stock_quantity).' bags left).');
        }
        foreach (['Tania, 10 kg tomato (placed)' => $placed, 'Tania, 5 kg tomato (processing)' => $processing,
            'Tania, 3 kg tomato (cancelled)' => $cancelled, 'Nasrin, 1 bag gypsum (completed)' => $completed] as $label => $order) {
            if ($order) {
                $this->command?->line(sprintf('  %-34s %s  %s  (%s)', $label, $order->reference(), route('orders.show', $order), $order->fresh()->status));
            }
        }
        $this->command?->line('  Received orders: Salma '.route('farmer.orders.index').', Mitu '.route('seller.orders.index').'. Password: "password".');
    }

    /** Find or create one F5 demo lot (with a copy of an F1 demo photo when one exists). */
    private function crop(CropListingService $listings, User $farmer, int $n, array $fields): ?CropListing
    {
        $existing = CropListing::withTrashed()->where('farmer_id', $farmer->id)->where('submission_token', $this->token($n))->first();
        if ($existing) {
            return $existing->trashed() ? null : $existing;
        }

        [$listing] = $listings->create($farmer, $fields, ['pickup', 'buyer_arranged'], $this->token($n), array_filter([$this->photo()]));

        return $listing;
    }

    private function product(AgriculturalProductService $products, User $seller, int $n): ?AgriculturalProduct
    {
        $existing = AgriculturalProduct::withTrashed()->where('seller_id', $seller->id)->where('submission_token', $this->token($n))->first();
        if ($existing) {
            return $existing->trashed() ? null : $existing;
        }

        [$product] = $products->create($seller, [
            'name' => 'Gypsum fertilizer (F5 demo)', 'brand' => null, 'category' => 'fertilizer', 'unit_code' => 'bag',
            'description' => 'Agricultural gypsum in 25 kg bags, for sulphur and calcium. A small stock for the order demo.',
            'district' => 'Bogura', 'public_area' => 'Sherpur, Bogura', 'delivery_notes' => null, 'unit_price' => '600', 'stock_quantity' => '5',
            'bulk_min_quantity' => null, 'bulk_min_unit_price' => null,
        ], ['pickup', 'seller_arranged'], $this->token($n));

        return $product;
    }

    /**
     * One demo order through the real cart and checkout, with a fixed confirmation token. $after (a status change) runs
     * only when the order is created now, never on a later run.
     */
    private function order(CartService $carts, CheckoutService $checkout, User $buyer, CropListing|AgriculturalProduct|null $item, string $quantity, int $n, ?callable $after = null): ?Order
    {
        $existing = Order::query()->purchasedBy($buyer)->where('confirmation_token', $this->token($n))->first();
        if ($existing || $item === null) {
            return $existing;
        }

        try {
            $carts->add($buyer, $item->fresh(), $quantity, $this->token(100 + $n));
            $group = ($item instanceof CropListing ? Order::CATALOG_CROP : Order::CATALOG_SUPPLY).'-'.$item->offerOwnerId();
            $review = $checkout->reviewCartGroup($buyer, $group, 'pickup');
            $review['token'] = $this->token($n);
            [$order] = $checkout->confirm($buyer, $review['token'], $review);
            if ($after) {
                $after($order);
            }

            return $order->fresh();
        } catch (Throwable $e) {
            $this->command?->warn("Demo order {$n} skipped: {$e->getMessage()}");

            return null;
        }
    }

    /** A copy of a stored F1 demo crop photo, or null (the listing is then saved without one). */
    private function photo(): ?UploadedFile
    {
        if ($this->photoFile === null) {
            $stored = CropListingPhoto::query()->whereHas('listing', fn ($q) => $q->where('submission_token', 'not like', self::TOKEN_PREFIX.'%'))->orderBy('id')->first();
            $bytes = $stored ? app(CropListingPhotoService::class)->read($stored->display_path) : null;
            if ($bytes === null) {
                return null;
            }
            $this->photoFile = tempnam(sys_get_temp_dir(), 'kb-f5-demo-');
            file_put_contents($this->photoFile, $bytes);
        }

        return new UploadedFile($this->photoFile, 'crop.jpg', 'image/jpeg', null, true);
    }

    private function token(int $n): string
    {
        return self::TOKEN_PREFIX.str_pad((string) $n, 12, '0', STR_PAD_LEFT);
    }
}
