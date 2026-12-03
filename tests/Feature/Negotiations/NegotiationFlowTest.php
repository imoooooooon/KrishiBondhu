<?php

namespace Tests\Feature\Negotiations;

use App\Models\AgriculturalProduct;
use App\Models\Bid;
use App\Models\BulkRequest;
use App\Models\PriceOffer;
use App\Models\PriceOfferEvent;
use App\Models\Role;
use App\Models\User;
use App\Services\NegotiationService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * F3 spec §7, §13, §15, §17 T05–T07, T10, T12, T16: taking turns, accepting, declining, withdrawing, who may act,
 * retries and stale tabs, the immutable agreement and the read-only handoff for F5.
 */
class NegotiationFlowTest extends TestCase
{
    use NegotiationHelpers, RefreshDatabase;

    public function test_t05_the_seller_accepts_the_first_offer(): void
    {
        $farmer = $this->farmer();
        $lot = $this->cropLot($farmer);
        $buyer = $this->buyer();
        $offer = $this->open($buyer, $lot, '100', '35');

        $this->actingAs($farmer)->get(route('negotiations.show', $offer))->assertOk()
            ->assertSee('Your turn: answer the latest proposal')->assertSee('Accept ৳35/kg for 100 kg');
        $this->actingAs($buyer)->get(route('negotiations.show', $offer))->assertOk()
            ->assertSee('Waiting for the farmer to answer')->assertDontSee('Accept ৳35/kg')->assertSee('Withdraw my proposal');

        $this->reply($farmer, $offer, 'accept')->assertRedirect(route('negotiations.show', $offer))->assertSessionHas('status', 'Price agreed. The agreement below is saved.');

        $fresh = $offer->fresh();
        $proposal = $fresh->events()->where('sequence', 1)->first();
        $this->assertSame([PriceOffer::STATUS_AGREED, '35.00', $proposal->id, null, 2], [$fresh->status, $fresh->agreed_unit_price, $fresh->accepted_event_id, $fresh->open_slot, $fresh->version]);
        $this->assertNotNull($fresh->agreed_at);
        $this->assertSame(['offer', 'accept'], $this->kinds($offer));
        // F3 never touches stock or the public price.
        $this->assertSame(['400.000', '40.00'], [$lot->fresh()->quantity, $lot->fresh()->price_per_unit]);

        foreach ([$buyer, $farmer] as $party) {
            $this->actingAs($party)->get(route('negotiations.show', $offer))
                ->assertSee('Agreement')->assertSee('3,500')->assertSee($party->is($buyer) ? 'Review order' : 'Price agreed. Not ordered yet.')->assertDontSee('Send counteroffer');
        }
    }

    public function test_t05_the_seller_declines_after_confirming(): void
    {
        $farmer = $this->farmer();
        $offer = $this->open($this->buyer(), $this->cropLot($farmer));

        $this->actingAs($farmer)->get(route('negotiations.show', [$offer, 'confirm' => 'decline']))->assertSee('Decline this offer?');
        $this->assertSame(PriceOffer::STATUS_WAITING_SELLER, $offer->fresh()->status, 'opening the confirmation changes nothing');
        $this->reply($farmer, $offer, 'reject', ['confirm' => null])->assertSessionHasErrors('confirm');
        $this->reply($farmer, $offer, 'reject')->assertSessionHas('status', 'You declined. This negotiation is closed.');

        $fresh = $offer->fresh();
        $this->assertSame([PriceOffer::STATUS_DECLINED, null, null, null], [$fresh->status, $fresh->agreed_unit_price, $fresh->accepted_event_id, $fresh->open_slot]);
        $this->assertSame(['offer', 'decline'], $this->kinds($offer));
    }

    public function test_t06_alternating_counteroffers_then_acceptance(): void
    {
        $farmer = $this->farmer();
        $buyer = $this->buyer();
        $offer = $this->open($buyer, $this->cropLot($farmer), '100', '35');

        // Only the latest proposal's recipient may counter.
        $this->reply($buyer, $offer, 'counter', ['unit_price' => '36'])->assertForbidden();
        $this->reply($farmer, $offer, 'counter', ['unit_price' => '38'])->assertSessionHasNoErrors();
        $this->assertSame([PriceOffer::STATUS_WAITING_BUYER, '38.00'], [$offer->fresh()->status, $offer->fresh()->current_unit_price]);
        $this->actingAs($buyer)->get(route('negotiations.show', $offer))->assertSee('Your turn')->assertSee('Accept ৳38/kg for 100 kg')->assertSee('3,800');

        $this->reply($buyer, $offer, 'counter', ['unit_price' => '36.50'])->assertSessionHasNoErrors();
        $this->reply($farmer, $offer, 'accept')->assertSessionHasNoErrors();

        $fresh = $offer->fresh();
        $this->assertSame([PriceOffer::STATUS_AGREED, '36.50', 4], [$fresh->status, $fresh->agreed_unit_price, $fresh->version]);
        $events = $fresh->events;
        $this->assertSame([1, 2, 3, 4], $events->pluck('sequence')->all());
        $this->assertSame(['offer', 'counter', 'counter', 'accept'], $events->pluck('kind')->all());
        $this->assertSame([$buyer->id, $farmer->id, $buyer->id, $farmer->id], $events->pluck('actor_id')->all());
        $this->assertSame(['35.00', '38.00', '36.50', '36.50'], $events->pluck('unit_price')->all());
        $this->assertSame($events[2]->id, $fresh->accepted_event_id, 'the agreement points at the accepted proposal');

        $this->actingAs($buyer)->get(route('negotiations.show', $offer))
            ->assertSeeInOrder(['You offered', 'The farmer sent a counteroffer', 'You sent a counteroffer', 'The farmer accepted']);
    }

    public function test_t06_the_buyer_accepts_or_declines_the_sellers_counter(): void
    {
        $seller = $this->seller();
        $product = $this->supply($seller);

        $accepting = $this->buyer();
        $a = $this->open($accepting, $product, '20', '410');
        $this->reply($seller, $a, 'counter', ['unit_price' => '430']);
        $this->reply($accepting, $a, 'accept')->assertSessionHasNoErrors();
        $this->assertSame([PriceOffer::STATUS_AGREED, '430.00'], [$a->fresh()->status, $a->fresh()->agreed_unit_price]);

        $declining = $this->buyer();
        $d = $this->open($declining, $product, '20', '410');
        $this->reply($seller, $d, 'counter', ['unit_price' => '430']);
        $this->reply($declining, $d, 'reject')->assertSessionHasNoErrors();
        $this->assertSame(PriceOffer::STATUS_DECLINED, $d->fresh()->status);
        $this->assertSame(['offer', 'counter', 'decline'], $this->kinds($d));
    }

    public function test_counter_prices_stay_inside_the_range_and_must_change(): void
    {
        $farmer = $this->farmer();
        $buyer = $this->buyer();
        $offer = $this->open($buyer, $this->cropLot($farmer), '100', '35');

        $this->reply($farmer, $offer, 'counter', ['unit_price' => '35'])->assertSessionHasErrors(['unit_price' => 'This is the price already on the table. To agree to it, choose Accept instead.']);
        $this->reply($farmer, $offer, 'counter', ['unit_price' => '40.01'])->assertSessionHasErrors('unit_price');
        $this->reply($farmer, $offer, 'counter', ['unit_price' => '31.99'])->assertSessionHasErrors(['unit_price' => 'This is below your own lowest bulk price for this item. Counter with a higher price, or change your bulk settings first.']);
        $this->reply($farmer, $offer, 'counter', ['unit_price' => '40'])->assertSessionHasNoErrors();

        $this->reply($buyer, $offer, 'counter', ['unit_price' => '31.99'])->assertSessionHasErrors(['unit_price' => 'This offer cannot be submitted. Try a different unit price.']);
        $this->reply($buyer, $offer, 'counter', ['unit_price' => '32'])->assertSessionHasNoErrors();
        $this->assertSame(['offer', 'counter', 'counter'], $this->kinds($offer));
    }

    public function test_t06_the_last_proposer_can_withdraw(): void
    {
        $farmer = $this->farmer();
        $buyer = $this->buyer();
        $offer = $this->open($buyer, $this->cropLot($farmer));

        $this->reply($farmer, $offer, 'withdraw')->assertForbidden(); // not the farmer's proposal
        $this->reply($buyer, $offer, 'withdraw')->assertSessionHas('status', 'You withdrew your proposal. This negotiation is closed.');
        $this->assertSame([PriceOffer::STATUS_WITHDRAWN, null], [$offer->fresh()->status, $offer->fresh()->open_slot]);

        // Finished: no more replies, but a new offer can start a new thread.
        $this->reply($farmer, $offer, 'accept')->assertStatus(409);
        $this->open($buyer, $offer->cropListing, '100', '36');
        $this->assertSame(2, PriceOffer::count());
    }

    public function test_t07_strangers_see_nothing_and_cannot_act(): void
    {
        $farmer = $this->farmer();
        $offer = $this->open($this->buyer(), $this->cropLot($farmer));
        $admin = User::factory()->withRoles(Role::ADMIN, Role::FARMER, Role::BUYER)->create();

        foreach ([$this->buyer(), $this->farmer(), $admin] as $stranger) {
            $this->actingAs($stranger)->get(route('negotiations.show', $offer))->assertNotFound();
            foreach (['accept', 'counter', 'reject', 'withdraw'] as $action) {
                $this->reply($stranger, $offer, $action, ['unit_price' => '36'])->assertNotFound();
            }
            $this->actingAs($stranger)->get(route('negotiations.index'))->assertOk()->assertDontSee($offer->item_name)->assertSee('No negotiations yet');
        }
        $this->assertSame(1, $offer->fresh()->version);
        $this->app['auth']->forgetGuards(); // a real guest, not the last signed-in user
        $this->get(route('negotiations.show', $offer))->assertRedirect(route('login'));
    }

    public function test_t07_nobody_accepts_their_own_proposal_or_acts_out_of_turn(): void
    {
        $farmer = $this->farmer();
        $buyer = $this->buyer();
        $offer = $this->open($buyer, $this->cropLot($farmer));

        $this->reply($buyer, $offer, 'accept')->assertForbidden();
        $this->reply($buyer, $offer, 'reject')->assertForbidden();
        $this->reply($farmer, $offer, 'counter', ['unit_price' => '37']);
        $this->reply($farmer, $offer, 'accept')->assertForbidden();
        $this->reply($farmer, $offer, 'counter', ['unit_price' => '38'])->assertForbidden();
        $this->assertSame(['offer', 'counter'], $this->kinds($offer));
    }

    public function test_t10_replies_are_safe_to_retry_and_stale_tabs_are_refused(): void
    {
        $farmer = $this->farmer();
        $buyer = $this->buyer();
        $offer = $this->open($buyer, $this->cropLot($farmer));
        $token = (string) Str::uuid();

        // The same counter twice (double tap): one event, one version bump.
        $this->reply($farmer, $offer, 'counter', ['unit_price' => '37', 'response_token' => $token, 'version' => 1])->assertSessionHasNoErrors();
        $this->reply($farmer, $offer, 'counter', ['unit_price' => '37', 'response_token' => $token, 'version' => 1])->assertRedirect(route('negotiations.show', $offer));
        $this->assertSame([2, ['offer', 'counter']], [$offer->fresh()->version, $this->kinds($offer)]);

        // The same token for a different reply, or by the other party: refused.
        $this->reply($farmer, $offer, 'counter', ['unit_price' => '38', 'response_token' => $token, 'version' => 1])->assertStatus(409);
        $this->reply($buyer, $offer, 'accept', ['response_token' => $token, 'version' => 2])->assertStatus(409);

        // A tab opened before the counter tries to answer the old proposal.
        $this->reply($buyer, $offer, 'accept', ['version' => 1])->assertStatus(409)->assertSee('This offer has changed. Review the latest proposal.')
            ->assertSee(route('negotiations.show', $offer), false);
        $this->assertSame([PriceOffer::STATUS_WAITING_BUYER, 2], [$offer->fresh()->status, $offer->fresh()->version]);

        // Accept twice with the same token: one agreement.
        $accept = (string) Str::uuid();
        $this->reply($buyer, $offer, 'accept', ['response_token' => $accept, 'version' => 2])->assertSessionHasNoErrors();
        $this->reply($buyer, $offer, 'accept', ['response_token' => $accept, 'version' => 2])->assertRedirect(route('negotiations.show', $offer));
        $this->assertSame([3, ['offer', 'counter', 'accept']], [$offer->fresh()->version, $this->kinds($offer)]);
    }

    public function test_t12_the_agreed_price_comes_from_the_saved_proposal_and_never_changes(): void
    {
        $farmer = $this->farmer();
        $buyer = $this->buyer();
        $lot = $this->cropLot($farmer, ['quantity' => '400', 'price_per_unit' => '40']);
        $offer = $this->open($buyer, $lot, '50.125', '37.25');

        // A forged accept with its own price and quantity: both ignored.
        $this->reply($farmer, $offer, 'accept', ['unit_price' => '40', 'quantity' => '1'])->assertSessionHasNoErrors();
        $fresh = $offer->fresh();
        $this->assertSame(['37.25', '50.125', '1867.16'], [$fresh->agreed_unit_price, $fresh->quantity, $fresh->subtotalAt((string) $fresh->agreed_unit_price)]);
        $this->actingAs($buyer)->get(route('negotiations.show', $offer))->assertSee('1,867.16');

        // The farmer reprices and sells part of the lot later: the agreement keeps its terms.
        $lot->fresh()->forceFill(['price_per_unit' => '45', 'bulk_min_unit_price' => '44', 'quantity' => '10'])->save();
        $again = $offer->fresh();
        $this->assertSame([PriceOffer::STATUS_AGREED, '37.25', '40.00'], [$again->effectiveStatus(), $again->agreed_unit_price, $again->listed_unit_price]);
        $this->actingAs($buyer)->get(route('negotiations.show', $offer))->assertSee('1,867.16')->assertDontSee('no longer available on these terms');
    }

    public function test_t16_the_f5_handoff_returns_only_the_buyers_agreed_terms(): void
    {
        $farmer = $this->farmer();
        $buyer = $this->buyer();
        $service = app(NegotiationService::class);

        $agreed = $this->open($buyer, $this->cropLot($farmer), '100', '35');
        $this->reply($farmer, $agreed, 'accept');
        $pending = $this->open($buyer, $this->cropLot($farmer), '100', '35');
        $declined = $this->open($buyer, $this->cropLot($farmer), '100', '35');
        $this->reply($farmer, $declined, 'reject');

        $terms = $service->acceptedForOrder($buyer, $agreed->id);
        $this->assertSame(['f3_price_offer', $agreed->id, 'crop', $agreed->crop_listing_id, $buyer->id, $farmer->id, '100.000', 'kg', 'BDT', '35.00'],
            [$terms['source'], $terms['source_id'], $terms['item_kind'], $terms['item_id'], $terms['buyer_id'], $terms['seller_id'], $terms['quantity'], $terms['unit_code'], $terms['currency'], $terms['agreed_unit_price']]);

        $refused = [[$farmer, $agreed->id], [$this->buyer(), $agreed->id], [$buyer, $pending->id], [$buyer, $declined->id]];
        // An F2 award's request id is a different namespace: it is never an F3 agreement.
        $request = BulkRequest::factory()->create(['buyer_id' => $buyer->id]);
        $refused[] = [$buyer, $request->id + 1000];
        foreach ($refused as [$who, $id]) {
            try {
                $service->acceptedForOrder($who, $id);
                $this->fail('the handoff must refuse this');
            } catch (ModelNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, Bid::count(), 'F3 never creates F2 offers');
    }

    public function test_a_negotiation_survives_removal_of_its_item(): void
    {
        $seller = $this->seller();
        $product = $this->supply($seller);
        $buyer = $this->buyer();
        $offer = $this->open($buyer, $product, '20', '420');
        $this->reply($seller, $offer, 'accept');

        AgriculturalProduct::whereKey($product->id)->first()->delete(); // soft delete, like the seller's "Remove"
        $this->actingAs($buyer)->get(route('negotiations.show', $offer))->assertOk()->assertSee('Organic compost')->assertSee('Agreement')
            ->assertSee('The item is no longer shown to buyers.');
    }

    public function test_bangla_thread_page(): void
    {
        $farmer = $this->farmer();
        $farmer->forceFill(['locale' => 'bn'])->save();
        $offer = $this->open($this->buyer(), $this->cropLot($farmer), '100', '35');

        $this->actingAs($farmer)->get(route('negotiations.show', $offer))->assertOk()
            ->assertSee('আপনার পালা')->assertSee('১০০')->assertSee('পাল্টা প্রস্তাব');
        $this->assertTrue(PriceOfferEvent::query()->exists());
    }
}
