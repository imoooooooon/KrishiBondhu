<?php

namespace Tests\Feature\BulkRequests;

use App\Models\Bid;
use App\Models\BulkRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** F2 spec §17 T07, T09, T10, T11, T14: farmers' offers, the Open requests board and privacy between farmers. */
class SubmitBidTest extends TestCase
{
    use BulkRequestHelpers, RefreshDatabase;

    public function test_a_farmer_offers_an_eligible_lot_and_the_server_copies_the_lot_details(): void
    {
        $request = $this->openRequest(null, ['wanted_grade' => 'sorted']);
        $farmer = $this->farmer();
        $lot = $this->lot($farmer);

        $this->actingAs($farmer)->get(route('bulk-requests.show', $request))
            ->assertOk()
            ->assertSee('Send your offer')
            ->assertSee('Potato — Diamant');

        $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $this->bidForm($lot, [
            'unit_price' => '৪২.৫০', 'farmer_id' => 999, 'listing_version' => 7, 'quantity' => '1',
        ]))->assertRedirect(route('bulk-requests.show', $request))->assertSessionHas('status');

        $bid = Bid::sole();
        $this->assertSame($farmer->id, $bid->farmer_id);
        $this->assertSame($lot->id, $bid->crop_listing_id);
        $this->assertSame($lot->version, $bid->listing_version);
        $this->assertSame('Potato — Diamant', $bid->offered_crop_name);
        $this->assertSame('42.50', (string) $bid->unit_price);
        $this->assertSame(2, $request->fresh()->version, 'the buyer\'s open comparison is now out of date');
        $this->assertSame('800.000', (string) $lot->fresh()->quantity, 'an offer reserves nothing');

        $this->actingAs($farmer)->get(route('bulk-requests.show', $request))
            ->assertSee('Your offer: Offer #'.$bid->id)
            ->assertSee('Waiting for the buyer')
            ->assertDontSee('Send your offer');
    }

    public function test_t07_only_farmers_may_offer_and_never_on_their_own_request(): void
    {
        $request = $this->openRequest();
        $buyerOnly = User::factory()->withRoles(Role::BUYER)->create();

        $this->actingAs($buyerOnly)->post(route('bulk-requests.bids.store', $request), ['submission_token' => 'x'])->assertForbidden();
        $this->actingAs($buyerOnly)->get(route('bulk-requests.show', $request))->assertNotFound();
        $this->actingAs($buyerOnly)->get(route('bulk-requests.index', ['view' => 'open']))->assertViewHas('view', 'mine');

        // A farmer who is also a buyer: their own request is not on their board and cannot be offered on.
        $dual = User::factory()->withRoles(Role::FARMER, Role::BUYER)->create();
        $own = $this->openRequest($dual, ['crop_name' => 'My own potato']);
        $lot = $this->lot($dual);
        $this->actingAs($dual)->get(route('bulk-requests.index', ['view' => 'open']))
            ->assertSee($request->crop_name)
            ->assertDontSee('My own potato');
        $this->actingAs($dual)->post(route('bulk-requests.bids.store', $own), $this->bidForm($lot))->assertForbidden();
        $this->actingAs($dual)->get(route('bulk-requests.show', $own))->assertOk()->assertDontSee('Send your offer');
        $this->assertSame(0, Bid::count());
    }

    public function test_t09_one_offer_per_farmer_and_a_retry_is_not_a_second_offer(): void
    {
        $request = $this->openRequest();
        $farmer = $this->farmer();
        $lot = $this->lot($farmer);
        $form = $this->bidForm($lot);

        $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $form)->assertRedirect();
        $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $form)
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'was already sent'));
        $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $this->bidForm($lot, ['unit_price' => '30']))
            ->assertSessionHasErrors('offer');

        $this->assertSame(1, Bid::count());
        $this->assertSame('42.50', (string) Bid::sole()->unit_price);
        $this->assertSame(2, $request->fresh()->version, 'only the first offer changed the request');
    }

    public function test_a_retry_after_the_request_closed_returns_the_original_offer(): void
    {
        $request = $this->openRequest();
        $farmer = $this->farmer();
        $form = $this->bidForm($this->lot($farmer));
        $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $form)->assertRedirect();
        $request->forceFill(['status' => 'closed', 'closed_at' => now()])->save();

        $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $form)
            ->assertRedirect(route('bulk-requests.show', $request))
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'was already sent'));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<string>}> */
    public static function ineligibleLots(): iterable
    {
        yield 'too small' => [['quantity' => '499.999'], ['pickup', 'farmer_arranged']];
        yield 'wrong unit' => [['unit_code' => 'tonne', 'quantity' => '5'], ['pickup', 'farmer_arranged']];
        yield 'wrong sorting' => [['quality_grade' => 'mixed'], ['pickup', 'farmer_arranged']];
        yield 'not graded' => [['quality_grade' => 'unspecified'], ['pickup', 'farmer_arranged']];
        yield 'no such delivery' => [[], ['pickup', 'buyer_arranged']];
        yield 'hidden' => [['status' => 'unpublished', 'published_at' => null], ['pickup', 'farmer_arranged']];
    }

    #[DataProvider('ineligibleLots')]
    public function test_t10_a_lot_that_cannot_fill_the_request_is_refused(array $lotOverrides, array $delivery): void
    {
        $request = $this->openRequest(null, ['wanted_grade' => 'sorted']);
        $farmer = $this->farmer();
        $lot = $this->lot($farmer, $lotOverrides, $delivery);

        $this->actingAs($farmer)->get(route('bulk-requests.show', $request))
            ->assertSee('You have no lot that can fill this request')
            ->assertDontSee('Send your offer');
        $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $this->bidForm($lot))
            ->assertSessionHasErrors('crop_listing_id');
        $this->assertSame(0, Bid::count());
    }

    public function test_t10_another_farmers_lot_and_a_removed_lot_are_refused(): void
    {
        $request = $this->openRequest();
        $farmer = $this->farmer();
        $this->lot($farmer);
        $otherFarmersLot = $this->lot($this->farmer());
        $removed = $this->lot($farmer);
        $removed->delete();

        $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $this->bidForm($otherFarmersLot))->assertSessionHasErrors('crop_listing_id');
        $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $this->bidForm($removed))->assertSessionHasErrors('crop_listing_id');
        $this->assertSame(0, Bid::count());
    }

    public function test_t08_offer_values_are_checked(): void
    {
        $request = $this->openRequest();
        $farmer = $this->farmer();
        $lot = $this->lot($farmer);
        $post = fn (array $overrides) => $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $this->bidForm($lot, $overrides));

        $post(['unit_price' => '0'])->assertSessionHasErrors('unit_price');
        $post(['unit_price' => '1,000'])->assertSessionHasErrors('unit_price');
        $post(['unit_price' => '1000000.01'])->assertSessionHasErrors('unit_price');
        $post(['available_on' => $this->daysFromToday(-1)])->assertSessionHasErrors('available_on');
        $post(['available_on' => $this->daysFromToday(11)])->assertSessionHasErrors('available_on'); // after needed-by
        $post(['note' => str_repeat('x', 501)])->assertSessionHasErrors('note');
        $this->assertSame(0, Bid::count());

        $post(['available_on' => $request->needed_by->toDateString(), 'unit_price' => '1000000'])->assertSessionHasNoErrors();
        $this->assertSame(1, Bid::count());
    }

    public function test_closed_awarded_and_expired_requests_take_no_new_offers(): void
    {
        $farmer = $this->farmer();
        $lot = $this->lot($farmer);

        foreach ([BulkRequest::factory()->closed(), BulkRequest::factory()->expired()] as $state) {
            $request = $state->create();
            // Not on the board, and a farmer who never offered cannot open it.
            $this->actingAs($farmer)->get(route('bulk-requests.index', ['view' => 'open']))->assertDontSee(route('bulk-requests.show', $request));
            $this->actingAs($farmer)->get(route('bulk-requests.show', $request))->assertNotFound();
            $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $this->bidForm($lot))->assertNotFound();
        }
        $this->assertSame(0, Bid::count());
    }

    public function test_a_farmer_whose_page_was_open_when_the_request_closed_is_told_nothing_was_saved(): void
    {
        $request = $this->openRequest();

        // A farmer who never offered: once the request is closed it is hidden from them (404).
        $late = $this->farmer();
        $lateLot = $this->lot($late);
        $this->actingAs($late)->get(route('bulk-requests.show', $request))->assertOk();
        BulkRequest::whereKey($request->id)->update(['status' => 'closed', 'closed_at' => now()]);
        $this->actingAs($late)->post(route('bulk-requests.bids.store', $request), $this->bidForm($lateLot))->assertNotFound();

        // A farmer who did offer can still open it; a second form (new token) gets the 409 page with the reason.
        $bidder = $this->farmer();
        $bidderLot = $this->lot($bidder);
        Bid::factory()->forLot($request, $bidderLot)->create();
        $this->actingAs($bidder)->post(route('bulk-requests.bids.store', $request), $this->bidForm($bidderLot))
            ->assertStatus(409)
            ->assertSee('This request was closed by the buyer.')
            ->assertSee(route('bulk-requests.show', $request));
        $this->assertSame(1, Bid::count());
    }

    public function test_t11_farmers_never_see_other_farmers_offers(): void
    {
        $request = $this->openRequest();
        $karim = $this->farmer();
        $salma = $this->farmer();
        $karimBid = $this->offer($request, $this->lot($karim, ['crop_name' => 'Karim potato']), '42.50');
        $salmaBid = $this->offer($request, $this->lot($salma, ['crop_name' => 'Salma potato']), '44.00');

        $this->actingAs($salma)->get(route('bulk-requests.show', $request))
            ->assertOk()
            ->assertSee('Offer #'.$salmaBid->id)
            ->assertSee('44')
            ->assertDontSee('Offer #'.$karimBid->id)
            ->assertDontSee('42.50')
            ->assertDontSee('Karim potato')
            ->assertDontSee($request->submission_token)
            ->assertDontSee($karimBid->submission_token)
            ->assertDontSee($request->buyer->phone)
            ->assertDontSee($request->buyer->name);

        $this->actingAs($salma)->get(route('bulk-requests.index', ['view' => 'my-bids']))
            ->assertSee('Offer #'.$salmaBid->id)
            ->assertDontSee('Offer #'.$karimBid->id);
    }

    public function test_the_open_board_is_soonest_first_and_marks_my_offers(): void
    {
        $farmer = $this->farmer();
        $later = $this->openRequest(null, ['crop_name' => 'Later onion', 'needed_by' => $this->daysFromToday(20)]);
        $sooner = $this->openRequest(null, ['crop_name' => 'Sooner potato', 'needed_by' => $this->daysFromToday(2)]);
        $this->offer($later, $this->lot($farmer));

        $this->actingAs($farmer)->get(route('bulk-requests.index'))
            ->assertViewHas('view', 'open') // a farmer without the Buyer role starts on the board
            ->assertSeeInOrder(['Sooner potato', 'Later onion'])
            ->assertSee('You sent an offer');
    }

    public function test_a_farmer_without_published_lots_is_pointed_to_add_one(): void
    {
        $request = $this->openRequest();

        $this->actingAs($this->farmer())->get(route('bulk-requests.show', $request))
            ->assertOk()
            ->assertSee('You have no lot that can fill this request')
            ->assertSee(route('farmer.listings.create'));
    }

    public function test_the_lot_picker_shows_only_my_eligible_lots(): void
    {
        $request = $this->openRequest();
        $farmer = $this->farmer();
        $this->lot($farmer, ['crop_name' => 'Big enough lot']);
        $this->lot($farmer, ['crop_name' => 'Too small lot', 'quantity' => '10']);
        $this->lot($this->farmer(), ['crop_name' => 'Neighbour lot']);

        $this->actingAs($farmer)->get(route('bulk-requests.show', $request))
            ->assertSee('Big enough lot')
            ->assertDontSee('Too small lot')
            ->assertDontSee('Neighbour lot');
    }

    public function test_crop_listing_id_must_be_a_number(): void
    {
        $request = $this->openRequest();
        $farmer = $this->farmer();
        $lot = $this->lot($farmer);

        $this->actingAs($farmer)->post(route('bulk-requests.bids.store', $request), $this->bidForm($lot, ['crop_listing_id' => 'abc']))
            ->assertSessionHasErrors('crop_listing_id');
        $this->assertSame(0, Bid::count());
    }
}
