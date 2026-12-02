<?php

namespace Tests\Feature\Negotiations;

use App\Models\CropListing;
use App\Models\PriceOffer;
use App\Models\PriceOfferEvent;
use App\Models\User;
use App\Services\AgriculturalProductService;
use App\Services\NegotiationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Feature\CropListings\CropListingHelpers;
use Tests\TestCase;

/**
 * F3 spec §13, §16, §17 T11 and T15: what happens to an open negotiation when the owner changes the item's terms,
 * hides it or the stock runs short; and that a failure halfway through a write leaves nothing behind.
 *
 * Chosen rule (documented in the spec §24): the item's terms_revision goes up when its price, unit, bulk threshold,
 * private minimum or published/hidden state changes. Text and photo edits do not change it. Stock is compared live.
 */
class ChangedTermsTest extends TestCase
{
    use CropListingHelpers, NegotiationHelpers {
        NegotiationHelpers::farmer insteadof CropListingHelpers;
        NegotiationHelpers::buyer insteadof CropListingHelpers;
    }
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** A lot the farmer can edit through the real form (an edit needs at least one photo). */
    private function editableLot(User $farmer): CropListing
    {
        return CropListing::factory()->for($farmer, 'farmer')->withPhotos()->withBulk('50.000', '32.00')
            ->create(['quantity' => '400.000', 'price_per_unit' => '40.00'])->fresh();
    }

    public function test_t11_a_price_change_closes_the_old_terms_and_a_fresh_offer_can_follow(): void
    {
        $farmer = $this->farmer();
        $lot = $this->editableLot($farmer);
        $buyer = $this->buyer();
        $offer = $this->open($buyer, $lot, '100', '35');

        // The farmer raises the price through the normal edit form (an older form without the bulk section).
        $this->actingAs($farmer)->patch(route('farmer.listings.update', $lot), $this->editForm($lot->fresh()->load('deliveryOptions'), ['price_per_unit' => '42']))
            ->assertSessionHasNoErrors();

        // Reading never changes data: the page shows "unavailable", the row is still open.
        $this->actingAs($buyer)->get(route('negotiations.show', $offer))->assertSee('This item is no longer available on these terms.')->assertDontSee('Send counteroffer');
        $this->actingAs($farmer)->get(route('negotiations.show', $offer))->assertDontSee('Accept ৳35/kg')->assertSee('Decline offer');
        $this->assertSame(PriceOffer::STATUS_WAITING_SELLER, $offer->fresh()->status);

        // Accepting the old price is refused, and the thread is closed for good (committed before the 409 page).
        $this->reply($farmer, $offer, 'accept')->assertStatus(409)->assertSee('This item is no longer available on these terms.');
        $this->assertSame([PriceOffer::STATUS_UNAVAILABLE, null, ['offer', 'unavailable']], [$offer->fresh()->status, $offer->fresh()->agreed_unit_price, $this->kinds($offer)]);
        $this->assertNull(PriceOfferEvent::where('kind', 'unavailable')->value('actor_id'));

        // The public page offers a fresh negotiation on the new terms.
        $this->actingAs($buyer)->get(route('marketplace.show', $lot))->assertSee('Send bulk offer');
        $fresh = $this->open($buyer, $lot, '100', '41');
        $this->assertSame(['42.00', PriceOffer::STATUS_WAITING_SELLER], [$fresh->listed_unit_price, $fresh->status]);
    }

    public function test_t11_a_text_edit_keeps_the_negotiation_going(): void
    {
        $farmer = $this->farmer();
        $lot = $this->editableLot($farmer);
        $offer = $this->open($this->buyer(), $lot, '100', '35');

        $this->actingAs($farmer)->patch(route('farmer.listings.update', $lot), $this->editForm($lot->fresh()->load('deliveryOptions'), ['quality_description' => 'Sorted again, very dry.']))
            ->assertSessionHasNoErrors();
        $this->reply($farmer, $offer, 'accept')->assertSessionHasNoErrors();
        $this->assertSame(PriceOffer::STATUS_AGREED, $offer->fresh()->status);
    }

    public function test_t11_changing_the_minimum_and_back_still_needs_a_new_offer(): void
    {
        $farmer = $this->farmer();
        $lot = $this->cropLot($farmer);
        $offer = $this->open($this->buyer(), $lot, '100', '35');

        $lot->fresh()->forceFill(['bulk_min_unit_price' => '30'])->save();
        $lot->fresh()->forceFill(['bulk_min_unit_price' => '32'])->save(); // the same terms as before…
        $this->assertSame(3, $lot->fresh()->terms_revision);
        $this->reply($farmer, $offer, 'counter', ['unit_price' => '38'])->assertStatus(409); // …but a new revision
        $this->assertSame(PriceOffer::STATUS_UNAVAILABLE, $offer->fresh()->status);
    }

    public function test_t11_hiding_the_item_or_selling_short_stops_acceptance_but_closing_still_works(): void
    {
        $seller = $this->seller();
        $product = $this->supply($seller); // 60 bags
        $buyerA = $this->buyer();
        $buyerB = $this->buyer();
        $a = $this->open($buyerA, $product, '50', '420');
        $b = $this->open($buyerB, $product, '20', '420');

        // Stock goes down to 30 through F25's own service (the row lock + version contract).
        $fresh = $product->fresh()->load('deliveryOptions');
        app(AgriculturalProductService::class)->update($fresh, $fresh->version, ['stock_quantity' => '30'], $fresh->deliveryMethods());
        $this->assertSame(1, $product->fresh()->terms_revision, 'stock is not a term: it is compared live');

        $this->reply($seller, $a, 'accept')->assertStatus(409);  // 50 > 30 bags
        $this->reply($seller, $b, 'accept')->assertSessionHasNoErrors(); // 20 <= 30 bags
        $this->assertSame([PriceOffer::STATUS_UNAVAILABLE, PriceOffer::STATUS_AGREED], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertSame('30.000', $product->fresh()->stock_quantity, 'an agreement never takes stock');

        // Hidden: the buyer's page says so; the buyer can still withdraw to close it.
        $c = $this->open($this->buyer(), $product, '10', '410');
        $hidden = $product->fresh();
        app(AgriculturalProductService::class)->setVisibility($hidden, $hidden->version, publish: false);
        $this->actingAs($c->buyer)->get(route('negotiations.show', $c))->assertSee('This item is no longer available on these terms.');
        $this->reply($c->buyer, $c, 'withdraw')->assertSessionHasNoErrors();
        $this->assertSame(PriceOffer::STATUS_WITHDRAWN, $c->fresh()->status);
    }

    public function test_an_outdated_open_thread_is_closed_when_the_buyer_makes_a_fresh_offer(): void
    {
        $lot = $this->cropLot();
        $buyer = $this->buyer();
        $old = $this->open($buyer, $lot, '100', '35');
        $lot->fresh()->forceFill(['price_per_unit' => '41'])->save();

        $new = $this->open($buyer, $lot, '100', '36');

        $this->assertNotSame($old->id, $new->id);
        $this->assertSame([PriceOffer::STATUS_UNAVAILABLE, ['offer', 'unavailable']], [$old->fresh()->status, $this->kinds($old)]);
        $this->assertSame(1, PriceOffer::query()->whereNotNull('open_slot')->count());
    }

    public function test_t15_a_failure_between_the_event_and_the_thread_update_leaves_nothing_behind(): void
    {
        $farmer = $this->farmer();
        $offer = $this->open($this->buyer(), $this->cropLot($farmer), '100', '35');
        $service = app(NegotiationService::class);

        // Simulate a crash right after the timeline event is written, before the thread is updated.
        PriceOfferEvent::created(fn () => throw new RuntimeException('simulated crash'));
        try {
            $service->respond($farmer, $offer, 'accept', 1, (string) Str::uuid());
            $this->fail('the simulated crash must surface');
        } catch (RuntimeException $e) {
            $this->assertSame('simulated crash', $e->getMessage());
        }
        try {
            $service->open($this->buyer(), $offer->cropListing, '100', '35', (string) Str::uuid());
            $this->fail('the simulated crash must surface');
        } catch (RuntimeException) {
        }
        PriceOfferEvent::flushEventListeners();

        $fresh = $offer->fresh();
        $this->assertSame([PriceOffer::STATUS_WAITING_SELLER, 1, null], [$fresh->status, $fresh->version, $fresh->agreed_unit_price]);
        $this->assertSame(['offer'], $this->kinds($offer), 'no orphan event');
        $this->assertSame(1, PriceOffer::count(), 'no thread without its opening event');
        $this->assertSame(1, PriceOfferEvent::count());
        $this->assertSame('400.000', $offer->cropListing->fresh()->quantity, 'no stock change');
    }
}
