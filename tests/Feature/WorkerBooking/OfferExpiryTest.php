<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\JobApplication;
use App\Models\WageOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F21: an offer can be accepted for 48 hours. Then its author may send a new one, and the other side may still counter. */
class OfferExpiryTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    public function test_an_offer_can_be_accepted_until_48_hours_have_passed(): void
    {
        $this->freezeSecond();
        [$farmer, $first, $second] = [$this->farmer(), $this->worker(), $this->worker()];
        $job = $this->job($farmer);
        $this->applyAlone($first, $job);
        $inTime = $this->latestApplication();
        $this->applyAlone($second, $job);
        $tooLate = $this->latestApplication();

        $this->travel(48)->hours();
        $this->farmerSays($farmer, $inTime, 'accept')->assertSessionHasNoErrors();
        $this->travel(1)->seconds();
        $this->farmerSays($farmer, $tooLate, 'accept')->assertSessionHasErrors(['offer' => 'This offer has expired. Send a new offer instead.']);

        $this->assertSame([JobApplication::STATUS_AGREED, JobApplication::STATUS_NEGOTIATING], [$inTime->fresh()->status, $tooLate->fresh()->status]);
        $this->actingAs($farmer)->get(route('farmer.jobs.applications.show', [$job, $tooLate]))->assertOk()
            ->assertSee('The latest offer has expired')->assertDontSee('Accept this offer')->assertSee('Send new offer');
    }

    public function test_the_author_of_an_expired_offer_can_send_a_new_one_but_not_before(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker()];
        $this->applyAlone($worker, $this->job($farmer));
        $application = $this->latestApplication();
        $old = $application->pendingOffer();

        $this->workerSays($worker, $application, 'counter', $this->wage('650'))->assertSessionHasErrors('offer');
        $this->travel(49)->hours();
        $this->workerSays($worker, $application, 'accept')->assertSessionHasErrors('offer'); // never one's own offer
        $this->workerSays($worker, $application, 'counter', $this->wage('650'))->assertSessionHasNoErrors();

        $this->assertSame(WageOffer::STATUS_EXPIRED, $old->fresh()->status);
        $this->assertSame(['650.00', 'worker'], [$application->fresh()->pendingOffer()->amount, $application->fresh()->pendingOffer()->side]);
        $this->farmerSays($farmer, $application->fresh(), 'accept')->assertSessionHasNoErrors(); // the new offer is fresh
        $this->actingAs($worker)->get(route('worker.applications.show', $application))->assertOk()->assertSee('Not answered within 48 hours');
    }

    public function test_the_other_side_can_still_counter_and_the_turn_moves_to_the_author(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker()];
        $this->applyAlone($worker, $this->job($farmer));
        $application = $this->latestApplication();
        $turns = fn () => [JobApplication::query()->waitingForFarmer($farmer)->count(), JobApplication::query()->waitingForWorker($worker)->count()];
        $this->assertSame([1, 0], $turns());

        $this->travel(49)->hours();
        $this->assertSame([0, 1], $turns());

        $this->farmerSays($farmer, $application, 'counter', $this->wage('600'))->assertSessionHasNoErrors();
        $this->assertSame([0, 1], $turns()); // now because the farmer's fresh offer waits for the worker
        $this->travel(49)->hours();
        $this->assertSame([1, 0], $turns());
    }
}
