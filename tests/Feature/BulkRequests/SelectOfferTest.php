<?php

namespace Tests\Feature\BulkRequests;

use App\Models\BulkRequest;
use App\Models\BulkRequestAward;
use App\Models\CropListing;
use App\Models\Role;
use App\Models\User;
use App\Services\BulkRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** F2 spec §17 T11–T18: the buyer's comparison, selection, close, expiry and the permanent award. */
class SelectOfferTest extends TestCase
{
    use BulkRequestHelpers, RefreshDatabase;

    /** Tania's 500 kg request with Karim at ৳42.50 and Salma at ৳44 (spec §13 worked example). */
    private function scenario(): array
    {
        $tania = $this->buyer();
        $request = $this->openRequest($tania, ['wanted_grade' => 'sorted']);
        $karim = $this->farmer();
        $salma = $this->farmer();
        $karimLot = $this->lot($karim, ['crop_name' => 'Potato — Diamant (Karim)']);
        $salmaLot = $this->lot($salma, ['crop_name' => 'Potato — Cardinal (Salma)']);
        $karimBid = $this->offer($request, $karimLot, '42.50');
        $salmaBid = $this->offer($request, $salmaLot, '44.00');

        return [$request->fresh(), $tania, $karim, $salma, $karimBid, $salmaBid, $karimLot, $salmaLot];
    }

    public function test_the_buyer_compares_offers_cheapest_first_with_exact_totals(): void
    {
        [$request, $tania, , , $karimBid, $salmaBid] = $this->scenario();

        $this->actingAs($tania)->get(route('bulk-requests.show', $request))
            ->assertOk()
            ->assertSee('2 offers')
            ->assertSeeInOrder(['Offer #'.$karimBid->id, '21,250.00', 'Offer #'.$salmaBid->id, '22,000.00'])
            ->assertSee('Potato — Diamant (Karim)')
            ->assertDontSee($karimBid->farmer->phone)
            ->assertDontSee($karimBid->farmer->name);
    }

    public function test_t12_the_buyer_may_select_a_more_expensive_offer_and_the_terms_are_frozen(): void
    {
        [$request, $tania, $karim, $salma, $karimBid, $salmaBid, , $salmaLot] = $this->scenario();

        // The confirmation box first; nothing is decided by a GET.
        $this->actingAs($tania)->get(route('bulk-requests.show', [$request, 'confirm_bid' => $salmaBid->id]))
            ->assertSee('Select Offer #'.$salmaBid->id.'?')
            ->assertSee('22,000.00');
        $this->assertSame(0, BulkRequestAward::count());

        $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $salmaBid]), $this->decision($request))
            ->assertRedirect(route('bulk-requests.show', $request))
            ->assertSessionHas('status');

        $award = BulkRequestAward::sole();
        $this->assertSame($salmaBid->id, $award->bid_id);
        $this->assertSame('44.00', (string) $award->agreed_unit_price);
        $this->assertSame('500.000', (string) $award->quantity);
        $this->assertSame('Potato — Cardinal (Salma)', $award->crop_name);
        $this->assertSame('farmer_arranged', $award->delivery_method);
        $this->assertSame(BulkRequest::STATUS_AWARDED, $request->fresh()->status);
        $this->assertSame('800.000', (string) $salmaLot->fresh()->quantity, 'no stock is reserved');

        // Each farmer sees only their own outcome; the losing farmer never sees the winning price.
        $this->actingAs($salma)->get(route('bulk-requests.show', $request))->assertSee('Selected')->assertSee('44');
        $this->actingAs($karim)->get(route('bulk-requests.show', $request))
            ->assertSee('Another offer selected')
            ->assertDontSee('Offer #'.$salmaBid->id)
            ->assertDontSee('22,000')
            ->assertDontSee('Potato — Cardinal');

        // The decision survives a reload, and later lot edits do not rewrite it.
        $salmaLot->forceFill(['price_per_unit' => '60.00', 'crop_name' => 'Renamed lot', 'version' => $salmaLot->version + 1])->save();
        $salmaLot->delete();
        $this->actingAs($tania)->get(route('bulk-requests.show', $request))
            ->assertSee('You selected Offer #'.$salmaBid->id)
            ->assertSee('22,000.00')
            ->assertSee('Potato — Cardinal (Salma)')
            ->assertSee('Listing unavailable')
            ->assertDontSee('Select this offer');
    }

    public function test_t13_selecting_the_same_offer_again_is_harmless_and_a_second_winner_is_refused(): void
    {
        [$request, $tania, , , $karimBid, $salmaBid] = $this->scenario();
        $form = $this->decision($request);

        $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $karimBid]), $form)->assertRedirect();
        $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $karimBid]), $form)->assertRedirect(); // retry
        $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $salmaBid]), $form)
            ->assertStatus(409)
            ->assertSee('You already selected another offer');
        $this->actingAs($tania)->patch(route('bulk-requests.close', $request), $this->decision($request))
            ->assertStatus(409)
            ->assertSee('An offer has already been selected');

        $this->assertSame(1, BulkRequestAward::count());
        $this->assertSame($karimBid->id, BulkRequestAward::sole()->bid_id);
        $this->assertSame(BulkRequest::STATUS_AWARDED, $request->fresh()->status);
    }

    public function test_t13_close_then_select_is_refused(): void
    {
        [$request, $tania, , , $karimBid] = $this->scenario();
        $form = $this->decision($request);

        $this->actingAs($tania)->patch(route('bulk-requests.close', $request), $form)->assertRedirect();
        $this->actingAs($tania)->patch(route('bulk-requests.close', $request), $form)->assertRedirect(); // retry: still closed
        $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $karimBid]), $form)
            ->assertStatus(409)
            ->assertSee('This request was closed by the buyer.');

        $this->assertSame(0, BulkRequestAward::count());
        $this->assertSame(BulkRequest::STATUS_CLOSED, $request->fresh()->status);
        $this->assertNotNull($request->fresh()->closed_at);
    }

    public function test_t14_a_comparison_opened_before_a_new_offer_arrived_is_out_of_date(): void
    {
        [$request, $tania, , , $karimBid] = $this->scenario();
        $stale = $this->decision($request);

        $this->offer($request, $this->lot($this->farmer()), '39.00'); // a cheaper offer arrives meanwhile

        $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $karimBid]), $stale)
            ->assertStatus(409)
            ->assertSee('Compare the offers again');
        $this->actingAs($tania)->patch(route('bulk-requests.close', $request), $stale)->assertStatus(409);
        $this->assertSame(0, BulkRequestAward::count());

        $this->actingAs($tania)->get(route('bulk-requests.show', $request))->assertSee('3 offers')->assertSee('39');
    }

    public function test_t11_only_the_buyer_decides_and_bids_are_scoped_to_their_request(): void
    {
        [$request, $tania, $karim, , $karimBid] = $this->scenario();
        $form = $this->decision($request);
        $otherRequest = $this->openRequest($tania);
        $otherBid = $this->offer($otherRequest, $this->lot($this->farmer()));

        $this->actingAs($karim)->post(route('bulk-requests.bids.accept', [$request, $karimBid]), $form)->assertNotFound();
        $this->actingAs($karim)->patch(route('bulk-requests.close', $request), $form)->assertNotFound();
        $admin = User::factory()->withRoles(Role::ADMIN)->create();
        $this->actingAs($admin)->get(route('bulk-requests.show', $request))->assertNotFound();
        $this->actingAs($admin)->post(route('bulk-requests.bids.accept', [$request, $karimBid]), $form)->assertNotFound();

        // The buyer cannot select another request's offer through this request's URL.
        $this->actingAs($tania)->post('/bulk-requests/'.$request->id.'/bids/'.$otherBid->id.'/accept', $form)->assertNotFound();
        $this->actingAs($tania)->get(route('bulk-requests.show', [$request, 'confirm_bid' => $otherBid->id]))->assertDontSee('Select Offer #'.$otherBid->id.'?');

        $this->assertSame(0, BulkRequestAward::count());
    }

    public function test_a_decision_needs_the_confirmation_and_a_version(): void
    {
        [$request, $tania, , , $karimBid] = $this->scenario();

        $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $karimBid]), ['version' => $request->version])
            ->assertSessionHasErrors('confirm');
        $this->actingAs($tania)->patch(route('bulk-requests.close', $request), ['confirm' => '1'])
            ->assertSessionHasErrors('version');
        $this->assertSame(BulkRequest::STATUS_OPEN, $request->fresh()->status);
    }

    public function test_t15_the_needed_by_day_is_the_last_day_in_bangladesh_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 12:00', CropListing::TIMEZONE));
        [$request, $tania, $karim, , $karimBid] = $this->scenario();
        $request->forceFill(['needed_by' => '2026-12-10'])->save();
        $hamid = $this->farmer();

        // 23:59 in Dhaka on the needed-by day (17:59 UTC): still open.
        $this->travelTo(Carbon::parse('2026-12-10 23:59', CropListing::TIMEZONE));
        $this->assertTrue($request->fresh()->isAcceptingOffers());
        $this->actingAs($hamid)->get(route('bulk-requests.index', ['view' => 'open']))->assertSee(route('bulk-requests.show', $request));

        // 00:00 in Dhaka the next day (still 10 December in UTC): expired everywhere.
        $this->travelTo(Carbon::parse('2026-12-11 00:00', CropListing::TIMEZONE));
        $this->assertSame(BulkRequest::STATUS_EXPIRED, $request->fresh()->effectiveStatus());
        $this->actingAs($hamid)->get(route('bulk-requests.index', ['view' => 'open']))->assertDontSee(route('bulk-requests.show', $request));
        $this->actingAs($hamid)->get(route('bulk-requests.show', $request))->assertNotFound();
        $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $karimBid]), $this->decision($request))
            ->assertStatus(409)->assertSee('expired');

        // Participants keep their history.
        $this->actingAs($tania)->get(route('bulk-requests.show', $request))->assertOk()->assertSee('This request expired.');
        $this->actingAs($karim)->get(route('bulk-requests.show', $request))->assertOk()->assertSee('Expired');
        $this->actingAs($karim)->get(route('bulk-requests.index', ['view' => 'my-bids']))->assertSee('Expired');
        $this->assertSame(0, BulkRequestAward::count());
    }

    public function test_t16_an_offer_whose_lot_changed_cannot_be_selected_but_others_can(): void
    {
        [$request, $tania, , , $karimBid, $salmaBid, $karimLot] = $this->scenario();
        $form = $this->decision($request);

        // Karim edits his lot after offering (any saved change raises the listing version).
        $karimLot->forceFill(['price_per_unit' => '41.00', 'version' => $karimLot->version + 1])->save();

        $this->actingAs($tania)->get(route('bulk-requests.show', $request))->assertSee('Lot changed: cannot be selected');
        $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $karimBid]), $form)
            ->assertStatus(409)
            ->assertSee('can no longer be selected');
        $this->assertSame(0, BulkRequestAward::count());

        $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $salmaBid]), $form)->assertRedirect();
        $this->assertSame($salmaBid->id, BulkRequestAward::sole()->bid_id);
    }

    public function test_t16_a_hidden_or_removed_lot_blocks_its_offer(): void
    {
        [$request, $tania, , , $karimBid, $salmaBid, $karimLot, $salmaLot] = $this->scenario();
        $karimLot->forceFill(['status' => 'unpublished'])->save();
        $salmaLot->delete();

        foreach ([$karimBid, $salmaBid] as $bid) {
            $this->actingAs($tania)->post(route('bulk-requests.bids.accept', [$request, $bid]), $this->decision($request))->assertStatus(409);
        }
        $this->assertSame(0, BulkRequestAward::count());
        $this->actingAs($tania)->get(route('bulk-requests.show', $request))->assertSee('Listing unavailable');
    }

    public function test_t17_a_failure_after_the_award_insert_rolls_back_both_rows(): void
    {
        [$request, $tania, , , $karimBid] = $this->scenario();

        // Make the second write of the transaction (marking the request awarded) fail.
        BulkRequest::updating(function () {
            throw new RuntimeException('simulated database failure');
        });

        try {
            app(BulkRequestService::class)->accept($tania, $request, $karimBid, $request->version);
            $this->fail('The simulated failure should have been thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('simulated database failure', $e->getMessage());
        } finally {
            BulkRequest::flushEventListeners();
        }

        $this->assertSame(0, BulkRequestAward::count(), 'no award without the awarded status');
        $this->assertSame(BulkRequest::STATUS_OPEN, $request->fresh()->status);

        // After the fault is gone, the same selection works.
        $award = app(BulkRequestService::class)->accept($tania, $request->fresh(), $karimBid, $request->fresh()->version);
        $this->assertSame($karimBid->id, $award->bid_id);
    }

    public function test_t18_totals_are_exact_and_rounded_to_the_poisha_only_after_multiplying(): void
    {
        $request = new BulkRequest(['quantity' => '12.345']);
        $this->assertSame('524.66', $request->subtotalAt('42.50'));   // 524.6625 -> 524.66
        $this->assertSame('0.01', (new BulkRequest(['quantity' => '0.001']))->subtotalAt('5.00')); // 0.005 -> 0.01 (half up)
        $this->assertSame('21250.00', (new BulkRequest(['quantity' => '500']))->subtotalAt('42.50'));
        $this->assertSame('1000000000000.00', (new BulkRequest(['quantity' => '1000000']))->subtotalAt('1000000.00'));

        // The award keeps the exact factors.
        [$req, $tania, , , $karimBid] = $this->scenario();
        $req->forceFill(['quantity' => '12.345'])->save();
        $karimBid->listing->forceFill(['quantity' => '12.345'])->save();
        $award = app(BulkRequestService::class)->accept($tania, $req->fresh(), $karimBid, $req->fresh()->version);
        $this->assertSame('12.345', (string) $award->fresh()->quantity);
        $this->assertSame('42.50', (string) $award->fresh()->agreed_unit_price);
        $this->assertSame('524.66', $award->fresh()->subtotal());
    }

    public function test_an_empty_comparison_says_no_offers_yet(): void
    {
        $tania = $this->buyer();
        $request = $this->openRequest($tania);

        $this->actingAs($tania)->get(route('bulk-requests.show', $request))
            ->assertOk()
            ->assertSee('No offers yet')
            ->assertSee('Close without selecting');
    }

    public function test_the_buyer_and_farmer_pages_work_in_bangla(): void
    {
        [$request, $tania, $karim] = $this->scenario();
        // A signed-in user's saved language wins over the session (SetLocale).
        $tania->forceFill(['locale' => 'bn'])->save();
        $karim->forceFill(['locale' => 'bn'])->save();

        $this->actingAs($tania)->get(route('bulk-requests.show', $request))
            ->assertOk()
            ->assertSee('এই প্রস্তাবটি বেছে নিন')
            ->assertSee('২১,২৫০.০০');
        $this->actingAs($karim)->get(route('bulk-requests.index', ['view' => 'my-bids']))
            ->assertOk()
            ->assertSee('ক্রেতার সিদ্ধান্তের অপেক্ষায়');
    }

    public function test_the_comparison_uses_the_same_number_of_queries_for_1_or_12_offers(): void
    {
        $tania = $this->buyer();
        $request = $this->openRequest($tania);
        $this->offer($request, $this->lot($this->farmer()));
        $count = function () use ($tania, $request) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($tania->fresh())->get(route('bulk-requests.show', $request))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $one = $count();
        foreach (range(1, 11) as $i) {
            $this->offer($request, $this->lot($this->farmer()));
        }

        $this->assertSame($one, $count());
    }
}
