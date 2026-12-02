<?php

namespace Database\Seeders;

use App\Models\Bid;
use App\Models\BulkRequest;
use App\Models\CropListing;
use App\Models\CropListingPhoto;
use App\Models\Role;
use App\Models\User;
use App\Services\BulkRequestService;
use App\Services\CropListingPhotoService;
use App\Services\CropListingService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Demo data for F2 (crop search and bulk requests), for development and the viva only. DELETE BEFORE RELEASE.
 *     php artisan db:seed --class=BulkRequestDemoSeeder      (also run by DemoSeeder)
 * Spec: docs/features/F2-crop-search-and-bulk-requests.md §19–20. Accounts: docs/demo-assets.md (password "password").
 *
 * 1. Search examples: six potato lots around Bogura, so "Potato + Bogura + Sorted + kg + up to ৳45" finds exactly
 *    Karim's and Salma's lots, and the ৳48 lot, the mixed lot, the tonne lot and a hidden lot drop out.
 * 2. Live walkthrough: Tania's open request for 500 kg of sorted potatoes, with Karim's offer at ৳42.50.
 *    Salma's offer (৳44) is left for you to send by hand.
 * 3. Other states: Nasrin's own open request (she cannot offer on it), one request with a selected offer,
 *    one closed without selection and one expired.
 *
 * Everything goes through CropListingService and BulkRequestService, exactly like the real pages.
 * Every fixture has a fixed submission token, so running this again finds it and adds nothing twice; dates stay
 * as they were on the first run. If the walkthrough request has expired or been decided since, a fresh one is
 * added (the earlier one and its decision are kept). Records you create yourself are never touched.
 */
class BulkRequestDemoSeeder extends Seeder
{
    use DemoAccounts;

    /** Fixed tokens for the demo fixtures: "f2de0000-…-0000000000NN". Easy to recognise in the database. */
    private const TOKEN_PREFIX = 'f2de0000-0000-4000-8000-';

    /** Walkthrough requests use numbers 100 and up (100, 101, …), one more each time the previous one has ended. */
    private const WALKTHROUGH_FIRST = 100;

    private const WALKTHROUGH_LAST = 199;

    /** @var array<string, string> photo key => temporary JPEG file */
    private array $photoFiles = [];

    public function run(CropListingService $listings, BulkRequestService $requests): void
    {
        if ($this->refuseInProduction()) {
            return;
        }

        $karim = $this->demoUser('01700000001', 'Karim Mia (demo farmer)', [Role::FARMER]);
        $salma = $this->demoUser('01700000002', 'Salma Khatun (demo farmer and worker)', [Role::FARMER, Role::WORKER]);
        $hamid = $this->demoUser('01700000004', 'Abdul Hamid (demo farmer)', [Role::FARMER]);
        $nasrin = $this->demoUser('01700000005', 'Nasrin Akter (demo farmer)', [Role::FARMER, Role::BUYER]);
        $tania = $this->demoUser('01700000006', 'Tania Rahman (demo buyer)', [Role::BUYER]);

        try {
            // ---- 1. Search examples (F2 lots) -----------------------------------------------------------
            $today = Carbon::parse(CropListing::today());
            $lot = fn (User $farmer, int $n, string $photo, array $fields, array $delivery, bool $visible = true) => $this->lot(
                $listings, $farmer, $n, $photo, $fields + ['harvest_date' => $today->copy()->subDays(4 + $n)->toDateString()], $delivery, $visible);

            $karimLot = $lot($karim, 1, 'potato_pile', [
                'crop_name' => 'Potato — Diamant (sorted)', 'quality_grade' => 'sorted', 'quantity' => '1500', 'unit_code' => 'kg',
                'price_per_unit' => '40', 'public_area' => 'Sherpur, Bogura',
                'quality_description' => 'Hand-sorted, medium to large tubers. Dry skin, no rot or cuts.',
                'delivery_notes' => 'Can deliver by pickup van within Bogura and to Dhaka by truck.',
            ], ['pickup', 'farmer_arranged']);
            $salmaLot = $lot($salma, 2, 'potato_dug', [
                'crop_name' => 'Potato — Cardinal (red, sorted)', 'quality_grade' => 'sorted', 'quantity' => '800', 'unit_code' => 'kg',
                'price_per_unit' => '43', 'public_area' => 'Shibganj, Bogura',
                'quality_description' => 'Red-skinned Cardinal, sorted by size. Cured for two weeks.',
                'delivery_notes' => null,
            ], ['buyer_arranged', 'farmer_arranged']);
            $hamidSorted = $lot($hamid, 3, 'potato_field', [
                'crop_name' => 'Potato — Granola (large, sorted)', 'quality_grade' => 'sorted', 'quantity' => '1000', 'unit_code' => 'kg',
                'price_per_unit' => '48', 'public_area' => 'Sariakandi, Bogura',
                'quality_description' => 'Large, even tubers for restaurants and chips. Sorted twice.',
                'delivery_notes' => null,
            ], ['pickup', 'farmer_arranged']);
            $hamidMixed = $lot($hamid, 4, 'potato_pile', [
                'crop_name' => 'Potato — mixed sizes', 'quality_grade' => 'mixed', 'quantity' => '900', 'unit_code' => 'kg',
                'price_per_unit' => '30', 'public_area' => 'Sariakandi, Bogura',
                'quality_description' => 'Mixed small and medium tubers straight from the field. Good for curry and mash.',
                'delivery_notes' => null,
            ], ['pickup', 'buyer_arranged']);
            $lot($nasrin, 5, 'potato_field', [
                'crop_name' => 'Potato (cold-store stock)', 'quality_grade' => 'sorted', 'quantity' => '4', 'unit_code' => 'tonne',
                'price_per_unit' => '38000', 'public_area' => 'Adamdighi, Bogura',
                'quality_description' => 'From a cold store, sorted and bagged in 50 kg sacks.',
                'delivery_notes' => 'Collect from the cold store gate.',
            ], ['pickup', 'buyer_arranged']);
            $lot($salma, 6, 'potato_dug', [
                'crop_name' => 'Potato — Diamant (sorted, small lot)', 'quality_grade' => 'sorted', 'quantity' => '600', 'unit_code' => 'kg',
                'price_per_unit' => '41', 'public_area' => 'Shibganj, Bogura',
                'quality_description' => 'Sorted Diamant, kept back for a regular buyer.',
                'delivery_notes' => null,
            ], ['pickup'], visible: false);

            // ---- 2. Live walkthrough ----------------------------------------------------------------------
            $walkthrough = $this->walkthrough($requests, $tania, $karim, $karimLot);

            // ---- 3. Other states --------------------------------------------------------------------------
            $nasrinRequest = $this->request($requests, $nasrin, 20, -1, [
                'crop_name' => 'Potato — Diamant', 'quantity' => '1000', 'unit_code' => 'kg', 'wanted_grade' => 'sorted',
                'target_price' => '42', 'public_area' => 'Uttara, Dhaka', 'delivery_method' => 'farmer_arranged', 'needed_by' => 7,
                'notes' => 'For a hotel kitchen. Weekly delivery possible if the quality is good.',
            ], function (BulkRequest $request) use ($requests, $karim, $karimLot) {
                $this->bid($requests, $karim, $request, $karimLot, 21, '40.50', 2, 'Same lot as on the marketplace. Delivery in two trips.');
            });

            $awarded = $this->request($requests, $tania, 30, -6, [
                'crop_name' => 'Potato', 'quantity' => '300', 'unit_code' => 'kg', 'wanted_grade' => 'mixed',
                'target_price' => null, 'public_area' => 'Karwan Bazar, Dhaka', 'delivery_method' => 'buyer_arranged', 'needed_by' => 5,
                'notes' => 'Any size is fine, for a canteen.',
            ], function (BulkRequest $request) use ($requests, $tania, $hamid, $hamidMixed) {
                $bid = $this->bid($requests, $hamid, $request, $hamidMixed, 31, '31.00', 1, 'Ready to load any morning.');
                if ($bid) {
                    $requests->accept($tania, $request->fresh(), $bid, $request->fresh()->version);
                }
            });

            $closed = $this->request($requests, $tania, 40, -4, [
                'crop_name' => 'Potato (sorted)', 'quantity' => '600', 'unit_code' => 'kg', 'wanted_grade' => 'sorted',
                'target_price' => '40', 'public_area' => 'Mirpur, Dhaka', 'delivery_method' => 'pickup', 'needed_by' => 4,
                'notes' => null,
            ], function (BulkRequest $request) use ($requests, $tania, $karim, $hamid, $karimLot, $hamidSorted) {
                $this->bid($requests, $karim, $request, $karimLot, 41, '41.00', 2, null);
                $this->bid($requests, $hamid, $request, $hamidSorted, 42, '47.00', 1, 'Larger tubers than usual.');
                $requests->close($tania, $request->fresh(), $request->fresh()->version);
            });

            $expired = $this->request($requests, $tania, 50, -9, [
                'crop_name' => 'Potato', 'quantity' => '200', 'unit_code' => 'kg', 'wanted_grade' => null,
                'target_price' => null, 'public_area' => 'Gulshan, Dhaka', 'delivery_method' => 'buyer_arranged', 'needed_by' => 3,
                'notes' => null,
            ], function (BulkRequest $request) use ($requests, $salma, $salmaLot) {
                $this->bid($requests, $salma, $request, $salmaLot, 51, '44.00', 1, null);
                // The needed-by date has passed: the request is now expired (worked out from the date, never stored).
                BulkRequest::whereKey($request->id)->toBase()->update(['needed_by' => Carbon::parse(CropListing::today())->subDays(1)->toDateString()]);
            });
        } finally {
            foreach ($this->photoFiles as $path) {
                @unlink($path);
            }
        }

        $this->report([
            'Walkthrough (Tania, open, Karim offered)' => $walkthrough,
            'Nasrin\'s own request (open, Karim offered)' => $nasrinRequest,
            'Offer selected (Tania chose Hamid)' => $awarded,
            'Closed without selection (Tania)' => $closed,
            'Expired (Tania, Salma offered)' => $expired,
        ]);
    }

    /**
     * Find or create one F2 demo lot through CropListingService (photos re-encoded and stored privately).
     * An existing lot is returned as it is now, even if you edited it.
     */
    private function lot(CropListingService $listings, User $farmer, int $n, string $photoKey, array $fields, array $delivery, bool $visible = true): ?CropListing
    {
        $token = $this->token($n);
        $existing = CropListing::withTrashed()->where('farmer_id', $farmer->id)->where('submission_token', $token)->first();
        if ($existing) {
            return $existing->trashed() ? null : $existing;
        }

        $photo = $this->photo($photoKey);
        [$listing] = $listings->create($farmer, $fields, $delivery, $token, $photo ? [$photo] : []);
        if (! $visible) {
            $listing = $listings->setVisibility($listing, $listing->version, publish: false);
        }

        return $listing;
    }

    /**
     * Find or create one demo request. $daysAgo backdates it so the lists look lived-in; needed_by is days from today.
     * $after adds its offers and decision, only when the request is created now (never on a later run).
     */
    private function request(BulkRequestService $requests, User $buyer, int $n, int $daysAgo, array $fields, callable $after): ?BulkRequest
    {
        $token = $this->token($n);
        $existing = BulkRequest::query()->ownedBy($buyer)->where('submission_token', $token)->first();
        if ($existing) {
            return $existing;
        }

        $fields['needed_by'] = Carbon::parse(CropListing::today())->addDays($fields['needed_by'])->toDateString();
        [$request] = $requests->post($buyer, $fields, $token);
        $when = now()->addDays($daysAgo);
        BulkRequest::whereKey($request->id)->toBase()->update(['created_at' => $when, 'updated_at' => $when]);

        try {
            $after($request);
        } catch (Throwable $e) {
            $this->command?->warn("Demo request {$request->reference()} was added, but not all its offers or decisions: {$e->getMessage()}");
        }

        return $request->fresh();
    }

    /** The walkthrough request: the newest one that still takes offers, or a fresh one if the last has ended. */
    private function walkthrough(BulkRequestService $requests, User $tania, User $karim, ?CropListing $karimLot): ?BulkRequest
    {
        $tokens = array_map(fn ($n) => $this->token($n), range(self::WALKTHROUGH_FIRST, self::WALKTHROUGH_LAST));
        $series = BulkRequest::query()->ownedBy($tania)->whereIn('submission_token', $tokens)->orderByDesc('id')->get();

        $current = $series->first(fn (BulkRequest $request) => $request->isAcceptingOffers());
        if ($current) {
            return $current;
        }

        $n = self::WALKTHROUGH_FIRST + $series->count();
        if ($n > self::WALKTHROUGH_LAST) {
            $this->command?->warn('Too many demo walkthrough requests already; none was added.');

            return null;
        }

        return $this->request($requests, $tania, $n, -1, [
            'crop_name' => 'Potato', 'quantity' => '500', 'unit_code' => 'kg', 'wanted_grade' => 'sorted',
            'target_price' => '45', 'public_area' => 'Motijheel, Dhaka', 'delivery_method' => 'farmer_arranged', 'needed_by' => 10,
            'notes' => 'Medium size for a restaurant kitchen, packed in 50 kg bags.',
        ], function (BulkRequest $request) use ($requests, $karim, $karimLot, $n) {
            $this->bid($requests, $karim, $request, $karimLot, 1000 + $n, '42.50', 3, 'Sorted Diamant from Sherpur. I bring it to Motijheel by truck.');
        });
    }

    /** One farmer's offer through BulkRequestService (the same checks as the offer form). */
    private function bid(BulkRequestService $requests, User $farmer, BulkRequest $request, ?CropListing $lot, int $n, string $price, int $availableInDays, ?string $note): ?Bid
    {
        if (! $lot) {
            $this->command?->warn("No demo offer from {$farmer->name} on {$request->reference()}: the demo lot was removed.");

            return null;
        }

        [$bid] = $requests->submitBid($farmer, $request->fresh(), [
            'crop_listing_id' => $lot->id,
            'unit_price' => $price,
            'available_on' => Carbon::parse(CropListing::today())->addDays($availableInDays)->toDateString(),
            'note' => $note,
        ], $this->token($n));

        return $bid;
    }

    /**
     * A potato photo for a new demo lot: a copy of a photo already on this computer (an F1 demo potato listing)
     * when there is one, otherwise downloaded once from Unsplash with the F1 seeder's list. Null = no photo.
     */
    private function photo(string $key): ?UploadedFile
    {
        if (! isset($this->photoFiles[$key])) {
            $bytes = $this->localPotatoPhoto($key);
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
            $this->photoFiles[$key] = tempnam(sys_get_temp_dir(), 'kb-f2-demo-');
            file_put_contents($this->photoFiles[$key], $bytes);
        }

        // A new UploadedFile each time: the service re-encodes it and writes its own private copy.
        return new UploadedFile($this->photoFiles[$key], $key.'.jpg', 'image/jpeg', null, true);
    }

    /** Bytes of a stored F1 demo potato photo (display size), if the F1 demo data is present. */
    private function localPotatoPhoto(string $key): ?string
    {
        $photos = CropListingPhoto::query()
            ->whereHas('listing', fn ($listing) => $listing->where('crop_name', 'like', 'Potato%')->where('submission_token', 'not like', self::TOKEN_PREFIX.'%'))
            ->orderBy('id')
            ->get();
        if ($photos->isEmpty()) {
            return null;
        }

        $index = array_search($key, array_keys(CropListingDemoSeeder::PHOTOS), true) ?: 0;

        return app(CropListingPhotoService::class)->read($photos[$index % $photos->count()]->display_path);
    }

    private function token(int $n): string
    {
        return self::TOKEN_PREFIX.str_pad((string) $n, 12, '0', STR_PAD_LEFT);
    }

    /** @param  array<string, ?BulkRequest>  $fixtures */
    private function report(array $fixtures): void
    {
        $this->command?->info('F2 demo: search /marketplace?q=Potato&area=Bogura&quality=sorted&unit=kg&max_price=45');
        foreach ($fixtures as $label => $request) {
            if ($request) {
                $this->command?->line(sprintf('  %-45s %s  %s  (%s)', $label, $request->reference(), route('bulk-requests.show', $request), $request->effectiveStatus()));
            }
        }
        $this->command?->line('  Buyer: Tania 01700000006. Farmers: Karim 01700000001, Salma 01700000002, Hamid 01700000004, Nasrin 01700000005 (farmer and buyer). Password: "password".');
    }
}
