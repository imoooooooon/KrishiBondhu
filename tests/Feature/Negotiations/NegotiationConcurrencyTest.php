<?php

namespace Tests\Feature\Negotiations;

use App\Exceptions\NegotiationConflictException;
use App\Models\CropListing;
use App\Models\PriceOffer;
use App\Models\PriceOfferEvent;
use App\Models\Role;
use App\Models\User;
use App\Services\NegotiationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * F3 spec §17 T13 and T14 with two REAL database connections and committed data (no RefreshDatabase here: its open
 * transaction would hide each connection's rows from the other). Everything this test creates is deleted in tearDown.
 *
 * The "first writer" is a second connection that takes the same lock the app takes first (the ITEM row), makes its
 * change and does not commit yet. The app's writer on the default connection must wait for that lock; after the
 * first writer commits, it must re-check the current rows and refuse what is no longer valid. Exactly one wins.
 */
class NegotiationConcurrencyTest extends TestCase
{
    private ?User $farmer = null;

    private ?User $buyer = null;

    private ?CropListing $lot = null;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--force' => true]); // no-op when the test database is already migrated
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
        // Wait at most 1 second for a row lock on the app's connection, so a blocked write fails fast.
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        $this->farmer = User::factory()->create(['phone' => '0178'.random_int(1000000, 9999999)]);
        $this->farmer->roles()->attach(Role::where('slug', Role::FARMER)->value('id'));
        $this->buyer = User::factory()->create(['phone' => '0177'.random_int(1000000, 9999999)]);
        $this->lot = CropListing::factory()->for($this->farmer, 'farmer')->withBulk('50.000', '32.00')
            ->create(['quantity' => '400.000', 'price_per_unit' => '40.00'])->fresh();
    }

    protected function tearDown(): void
    {
        DB::connection('second')->rollBack(0);
        DB::disconnect('second');
        if ($this->lot) {
            $offerIds = PriceOffer::where('crop_listing_id', $this->lot->id)->pluck('id');
            PriceOffer::whereKey($offerIds)->toBase()->update(['accepted_event_id' => null, 'agreed_unit_price' => null, 'agreed_at' => null, 'status' => 'declined', 'open_slot' => null, 'closed_at' => now()]);
            PriceOfferEvent::whereIn('price_offer_id', $offerIds)->delete();
            PriceOffer::whereKey($offerIds)->delete();
            $this->lot->deliveryOptions()->delete();
            CropListing::withTrashed()->whereKey($this->lot->id)->forceDelete();
        }
        foreach ([$this->buyer, $this->farmer] as $user) {
            $user?->roles()->detach();
            $user?->delete();
        }
        parent::tearDown();
    }

    private function openThread(): PriceOffer
    {
        [$offer] = app(NegotiationService::class)->open($this->buyer, $this->lot, '100', '35', (string) Str::uuid());

        return $offer;
    }

    /** Assert that $write had to wait for the other connection's lock (and gave up after 1 second). */
    private function assertBlocked(callable $write): void
    {
        try {
            $write();
            $this->fail('the write should have waited for the other connection\'s lock');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
        }
    }

    public function test_t13_accept_racing_a_counter_at_the_same_version_only_one_wins(): void
    {
        $offer = $this->openThread();
        $second = DB::connection('second');

        // Writer 1: the seller's counter from another tab, in the app's lock order (item row, then the thread),
        // then the event and the new state. Not committed yet.
        $second->beginTransaction();
        $second->table('crop_listings')->where('id', $this->lot->id)->lockForUpdate()->first();
        $second->table('price_offers')->where('id', $offer->id)->lockForUpdate()->first();
        $second->table('price_offer_events')->insert(['price_offer_id' => $offer->id, 'sequence' => 2, 'kind' => 'counter',
            'actor_id' => $this->farmer->id, 'unit_price' => '37.00', 'response_token' => (string) Str::uuid(), 'created_at' => now()]);
        $second->table('price_offers')->where('id', $offer->id)->update(['status' => 'waiting_buyer', 'current_unit_price' => '37.00', 'version' => 2]);

        // Writer 2 (the app): the seller's accept from a tab opened at version 1. It must wait.
        $accept = fn () => app(NegotiationService::class)->respond($this->farmer, $offer, 'accept', 1, (string) Str::uuid());
        $this->assertBlocked($accept);

        // Writer 1 commits; writer 2 tries again on the current rows and is refused as out of date.
        $second->commit();
        try {
            $accept();
            $this->fail('the accept must be refused');
        } catch (NegotiationConflictException $e) {
            $this->assertSame('This offer has changed. Review the latest proposal.', $e->reason);
        }

        $fresh = $offer->fresh();
        $this->assertSame([PriceOffer::STATUS_WAITING_BUYER, 2, null], [$fresh->status, $fresh->version, $fresh->agreed_unit_price]);
        $this->assertSame(['offer', 'counter'], PriceOfferEvent::where('price_offer_id', $offer->id)->orderBy('sequence')->pluck('kind')->all());
    }

    public function test_t13_two_first_offers_by_the_same_buyer_make_one_open_thread(): void
    {
        $second = DB::connection('second');

        // Writer 1: the same buyer's first tap opens a thread under the item lock, not committed yet.
        $second->beginTransaction();
        $second->table('crop_listings')->where('id', $this->lot->id)->lockForUpdate()->first();
        $id = $second->table('price_offers')->insertGetId([
            'buyer_id' => $this->buyer->id, 'seller_id' => $this->farmer->id, 'crop_listing_id' => $this->lot->id,
            'item_name' => $this->lot->crop_name, 'unit_code' => 'kg', 'currency' => 'BDT', 'quantity' => '100', 'listed_unit_price' => '40.00',
            'terms_revision' => $this->lot->terms_revision, 'status' => 'waiting_seller', 'open_slot' => 1, 'current_unit_price' => '35.00',
            'version' => 1, 'submission_token' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $second->table('price_offer_events')->insert(['price_offer_id' => $id, 'sequence' => 1, 'kind' => 'offer',
            'actor_id' => $this->buyer->id, 'unit_price' => '35.00', 'created_at' => now()]);

        // Writer 2: a second tab's first offer (different form token). It waits for the item lock…
        $open = fn () => app(NegotiationService::class)->open($this->buyer, $this->lot, '120', '36', (string) Str::uuid());
        $this->assertBlocked($open);

        // …and after writer 1 commits it finds that thread instead of making a second one.
        $second->commit();
        [$offer, $result] = $open();
        $this->assertSame([$id, NegotiationService::ALREADY_OPEN], [$offer->id, $result]);
        $this->assertSame(1, PriceOffer::where('crop_listing_id', $this->lot->id)->whereNotNull('open_slot')->count());
        $this->assertSame(1, PriceOfferEvent::where('price_offer_id', $id)->count());
    }

    public function test_t14_an_owner_price_edit_racing_an_acceptance_closes_the_old_terms(): void
    {
        $offer = $this->openThread();
        $second = DB::connection('second');

        // Writer 1: the farmer's edit (CropListingService locks the same row) raises the price. Not committed yet.
        $second->beginTransaction();
        $second->table('crop_listings')->where('id', $this->lot->id)->lockForUpdate()->first();
        $second->table('crop_listings')->where('id', $this->lot->id)
            ->update(['price_per_unit' => '45.00', 'terms_revision' => $this->lot->terms_revision + 1, 'version' => $this->lot->version + 1]);

        // Writer 2: the farmer accepts the old offer in another tab. It waits for the item lock.
        $accept = fn () => app(NegotiationService::class)->respond($this->farmer, $offer, 'accept', 1, (string) Str::uuid());
        $this->assertBlocked($accept);

        $second->commit();
        try {
            $accept();
            $this->fail('the old terms must not be accepted');
        } catch (NegotiationConflictException $e) {
            $this->assertStringContainsString('no longer available on these terms', $e->reason);
        }

        // Serial outcome: the edit happened first, so the thread was closed (and that was committed), never agreed.
        $fresh = $offer->fresh();
        $this->assertSame([PriceOffer::STATUS_UNAVAILABLE, null], [$fresh->status, $fresh->agreed_unit_price]);
        $this->assertSame('45.00', $this->lot->fresh()->price_per_unit);
    }
}
