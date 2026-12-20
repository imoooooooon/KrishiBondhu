<?php

namespace Database\Seeders;

use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\CropListingPhoto;
use App\Models\PriceOffer;
use App\Models\Role;
use App\Models\User;
use App\Services\CropListingPhotoService;
use App\Services\CropListingService;
use App\Services\NegotiationService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Demo data for F3 (limited bulk price negotiation), for development and the viva only. DELETE BEFORE RELEASE.
 *     php artisan db:seed --class=NegotiationDemoSeeder      (also run by DemoSeeder, after F1 and F25)
 * Spec: docs/features/F3-limited-bulk-price-negotiation.md §19–20. Accounts: docs/demo-assets.md (password "password").
 *
 * 1. Live walkthrough (left for you to do by hand): Karim's red potato lot, ৳40/kg, bulk offers from 50 kg.
 *    Tania offers 100 kg at ৳35, Karim counters ৳37, Tania accepts. No thread is seeded for this pair.
 * 2. Live supply walkthrough: Nasrin (farmer and buyer) negotiates on Mitu's existing BRRI dhan28 seed (F25 demo).
 * 3. Seeded examples, so every inbox state is visible at once:
 *    - Tania ↔ Salma, red onion: Salma countered, so it is Tania's turn;
 *    - Nasrin ↔ Karim, red potato: agreed after one counter (Completed tab; same stock as the live walkthrough);
 *    - Karim ↔ Mitu, organic compost: Karim's offer waits for Mitu (a farmer buying a farm supply).
 *
 * Everything goes through CropListingService and NegotiationService, exactly like the real pages. Every fixture has a
 * fixed token ("f3de0000-…"), so running this again finds it and adds nothing twice. Replies are added only when their
 * thread is created now, so a reply you made by hand is never repeated or changed. Records you create yourself and the
 * F1/F25 demo items are never edited: the seeded supply thread only reads Mitu's existing product.
 */
class NegotiationDemoSeeder extends Seeder
{
    use DemoAccounts;

    private const TOKEN_PREFIX = 'f3de0000-0000-4000-8000-';

    /** @var array<string, string> crop name pattern => temporary JPEG file */
    private array $photoFiles = [];

    public function run(CropListingService $listings, NegotiationService $negotiations): void
    {
        if ($this->refuseInProduction()) {
            return;
        }

        $karim = $this->demoUser('01700000001', 'Karim Mia (demo farmer)', [Role::FARMER]);
        $salma = $this->demoUser('01700000002', 'Salma Khatun (demo farmer and worker)', [Role::FARMER, Role::WORKER]);
        $nasrin = $this->demoUser('01700000005', 'Nasrin Akter (demo farmer)', [Role::FARMER, Role::BUYER]);
        $tania = $this->demoUser('01700000006', 'Tania Rahman (demo buyer)', [Role::BUYER]);
        $mitu = $this->demoUser('01700000013', 'Mitu Agro Store (demo seller)', [Role::SELLER]);

        try {
            $today = Carbon::parse(CropListing::today());
            $potato = $this->lot($listings, $karim, 1, 'Potato%', 'potato_pile', [
                'crop_name' => 'Potato — Cardinal (red)', 'quality_grade' => 'sorted', 'quantity' => '400', 'unit_code' => 'kg',
                'price_per_unit' => '40', 'bulk_min_quantity' => '50', 'bulk_min_unit_price' => '32',
                'harvest_date' => $today->copy()->subDays(5)->toDateString(), 'district' => 'Joypurhat', 'public_area' => 'Kalai, Joypurhat',
                'quality_description' => 'Red-skinned Cardinal, sorted by size. Dry and cured, no cuts.',
                'delivery_notes' => 'Bulk buyers: I can load a truck at Kalai bazaar.',
            ], ['pickup', 'farmer_arranged']);
            $onion = $this->lot($listings, $salma, 2, 'Red onion%', 'onion_pile', [
                'crop_name' => 'Red onion — Taherpuri', 'quality_grade' => 'mixed', 'quantity' => '900', 'unit_code' => 'kg',
                'price_per_unit' => '58', 'bulk_min_quantity' => '100', 'bulk_min_unit_price' => '50',
                'harvest_date' => $today->copy()->subDays(9)->toDateString(), 'district' => 'Bogura', 'public_area' => 'Shibganj, Bogura',
                'quality_description' => 'Mixed sizes, dried for three weeks. Packed in 40 kg net bags.',
                'delivery_notes' => null,
            ], ['pickup', 'buyer_arranged']);
            // F25's demo product (AgriculturalProductDemoSeeder). Only read, never changed.
            $compost = AgriculturalProduct::query()->where('seller_id', $mitu->id)->where('name', 'Organic compost (vermicompost)')->first();

            $taniaOnion = $this->thread($negotiations, $tania, $onion, 11, '300', '52', function (PriceOffer $offer) use ($negotiations, $salma) {
                $negotiations->respond($salma, $offer, 'counter', $offer->version, $this->token(111), '55');
            });
            $nasrinPotato = $this->thread($negotiations, $nasrin, $potato, 12, '200', '36', function (PriceOffer $offer) use ($negotiations, $karim, $nasrin) {
                $offer = $negotiations->respond($karim, $offer, 'counter', $offer->version, $this->token(121), '38');
                $negotiations->respond($nasrin, $offer, 'accept', $offer->version, $this->token(122));
            });
            $karimCompost = $this->thread($negotiations, $karim, $compost, 13, '20', '420', fn () => null);
        } finally {
            foreach ($this->photoFiles as $path) {
                @unlink($path);
            }
        }

        $this->command?->info('F3 demo (bulk price negotiation):');
        if ($potato) {
            $this->command?->line('  Live walkthrough: sign in as Tania 01700000006, open '.route('marketplace.show', $potato).' and offer 100 kg at ৳35.');
        }
        foreach (['Tania ↔ Salma onion (Tania\'s turn)' => $taniaOnion, 'Nasrin ↔ Karim potato (agreed)' => $nasrinPotato, 'Karim ↔ Mitu compost (Mitu\'s turn)' => $karimCompost] as $label => $offer) {
            if ($offer) {
                $this->command?->line(sprintf('  %-38s %s  %s  (%s)', $label, $offer->reference(), route('negotiations.show', $offer), $offer->fresh()->effectiveStatus()));
            }
        }
        $this->command?->line('  Supply walkthrough: Nasrin 01700000005 on Mitu\'s "Boro rice seed — BRRI dhan28" in '.route('shop.index').'. Password: "password".');
    }

    /** Find or create one F3 demo lot through CropListingService (photo re-encoded and stored privately). */
    private function lot(CropListingService $listings, User $farmer, int $n, string $photoLike, string $photoKey, array $fields, array $delivery): ?CropListing
    {
        $existing = CropListing::withTrashed()->where('farmer_id', $farmer->id)->where('submission_token', $this->token($n))->first();
        if ($existing) {
            return $existing->trashed() ? null : $existing;
        }

        $photo = $this->photo($photoLike, $photoKey);
        [$listing] = $listings->create($farmer, $fields, $delivery, $this->token($n), $photo ? [$photo] : []);

        return $listing;
    }

    /**
     * Find or open one demo negotiation. $after adds its replies, only when the thread is opened now.
     * Skipped (with a note) when its item is missing or no longer takes offers on these terms.
     */
    private function thread(NegotiationService $negotiations, User $buyer, CropListing|AgriculturalProduct|null $item, int $n, string $quantity, string $price, callable $after): ?PriceOffer
    {
        $existing = PriceOffer::query()->where('buyer_id', $buyer->id)->where('submission_token', $this->token($n))->first();
        if ($existing) {
            return $existing;
        }
        if ($item === null) {
            $this->command?->warn("Demo negotiation {$n} skipped: its demo item is missing (run the F1/F25 demo seeders first).");

            return null;
        }

        try {
            [$offer, $result] = $negotiations->open($buyer, $item, $quantity, $price, $this->token($n));
            if ($result === NegotiationService::OPENED) {
                $after($offer);
            }

            return $offer->fresh();
        } catch (Throwable $e) {
            $this->command?->warn("Demo negotiation {$n} skipped: {$e->getMessage()}");

            return null;
        }
    }

    /**
     * A crop photo for a new demo lot: a copy of a photo already stored for an F1 demo listing of that crop, or a
     * download from Unsplash with the F1 seeder's list. Null = no photo (the listing is then saved without one).
     */
    private function photo(string $cropLike, string $key): ?UploadedFile
    {
        if (! isset($this->photoFiles[$key])) {
            $stored = CropListingPhoto::query()
                ->whereHas('listing', fn ($listing) => $listing->where('crop_name', 'like', $cropLike)->where('submission_token', 'not like', self::TOKEN_PREFIX.'%'))
                ->orderBy('id')->first();
            $bytes = $stored ? app(CropListingPhotoService::class)->read($stored->display_path) : null;
            if ($bytes === null) {
                $f1 = new CropListingDemoSeeder;
                $f1->setCommand($this->command);
                $downloaded = $f1->downloadPhotos([$key])[$key] ?? null;
                $bytes = $downloaded ? file_get_contents($downloaded->getRealPath()) : null;
                if ($downloaded) {
                    @unlink($downloaded->getRealPath());
                }
            }
            if ($bytes === null) {
                return null;
            }
            $this->photoFiles[$key] = tempnam(sys_get_temp_dir(), 'kb-f3-demo-');
            file_put_contents($this->photoFiles[$key], $bytes);
        }

        return new UploadedFile($this->photoFiles[$key], $key.'.jpg', 'image/jpeg', null, true);
    }

    private function token(int $n): string
    {
        return self::TOKEN_PREFIX.str_pad((string) $n, 12, '0', STR_PAD_LEFT);
    }
}
