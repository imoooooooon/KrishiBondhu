<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\JobApplication;
use App\Models\WageOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F21: offers and counteroffers between the job's farmer and the applicant or group leader. */
class WageNegotiationTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    public function test_offers_and_counteroffers_keep_the_full_history_until_one_is_accepted(): void
    {
        $farmer = $this->farmer();
        $worker = $this->worker();
        $this->applyAlone($worker, $this->job($farmer), $this->wage('800'));
        $application = $this->latestApplication();

        $this->farmerSays($farmer, $application, 'counter', $this->wage('650'))->assertSessionHasNoErrors();
        $this->workerSays($worker, $application->fresh(), 'counter', $this->wage('720'))->assertSessionHasNoErrors();
        $this->farmerSays($farmer, $application->fresh(), 'accept')
            ->assertRedirect(route('farmer.jobs.applications.show', [$application->farm_job_id, $application]))
            ->assertSessionHasNoErrors();

        $offers = $application->offers()->get();
        $this->assertSame(['800.00', '650.00', '720.00'], $offers->pluck('amount')->all());
        $this->assertSame(['worker', 'farmer', 'worker'], $offers->pluck('side')->all());
        $this->assertSame(['superseded', 'superseded', 'accepted'], $offers->pluck('status')->all());
        $this->assertSame([$farmer->id, $worker->id, $farmer->id], $offers->pluck('responded_by_id')->all());
        $this->assertTrue($offers->every(fn (WageOffer $offer) => $offer->responded_at !== null && $offer->pending_slot === null));
        $this->assertSame(JobApplication::STATUS_AGREED, $application->fresh()->status);
        $this->assertSame('720.00', $application->fresh()->acceptedOffer()->amount);

        $this->actingAs($worker)->get(route('worker.applications.show', $application))->assertOk()
            ->assertSeeInOrder(['800.00', '650.00', '720.00'])->assertSee('Waiting for the farmer to confirm');
    }

    public function test_a_counteroffer_can_change_the_basis_and_records_unit_and_scope(): void
    {
        $farmer = $this->farmer();
        [$leader, $member] = [$this->worker(), $this->worker()];
        $this->applyAsGroup($leader, $this->groupLedBy($leader, $member), $this->job($farmer), [$member]);
        $application = $this->latestApplication();

        $this->farmerSays($farmer, $application, 'counter', $this->wage('12', 'unit', ['unit_label' => 'sack']))->assertSessionHasNoErrors();
        $this->workerSays($leader, $application->fresh(), 'counter', $this->wage('2500', 'task', ['task_scope' => 'whole_group']))->assertSessionHasNoErrors();

        $offers = $application->offers()->get();
        $this->assertSame(['unit', 'sack', null], [$offers[1]->wage_basis, $offers[1]->unit_label, $offers[1]->task_scope]);
        $this->assertSame(['task', null, 'whole_group'], [$offers[2]->wage_basis, $offers[2]->unit_label, $offers[2]->task_scope]);
        $this->assertSame('2500.00', $offers[2]->estimate(2)); // whole group: the amount itself, not × workers
    }

    public function test_nobody_can_accept_or_counter_their_own_offer(): void
    {
        $farmer = $this->farmer();
        $worker = $this->worker();
        $this->applyAlone($worker, $this->job($farmer));
        $application = $this->latestApplication();

        $this->workerSays($worker, $application, 'accept')->assertSessionHasErrors(['offer' => 'You made this offer. Wait for the other side to answer it.']);
        $this->workerSays($worker, $application, 'counter', $this->wage('900'))->assertSessionHasErrors('offer');

        $this->farmerSays($farmer, $application, 'counter', $this->wage('600'));
        $this->farmerSays($farmer, $application->fresh(), 'accept')->assertSessionHasErrors('offer');

        $this->assertSame(JobApplication::STATUS_NEGOTIATING, $application->fresh()->status);
        $this->assertSame(2, $application->offers()->count());
    }

    public function test_a_superseded_offer_cannot_be_accepted_from_an_old_page(): void
    {
        $farmer = $this->farmer();
        $worker = $this->worker();
        $this->applyAlone($worker, $this->job($farmer), $this->wage('800'));
        $application = $this->latestApplication();
        $first = $application->pendingOffer();

        $this->farmerSays($farmer, $application, 'counter', $this->wage('600'));
        $this->workerSays($worker, $application->fresh(), 'counter', $this->wage('700'));

        // The farmer's old tab still shows the worker's first offer (800) and accepts it.
        $this->actingAs($farmer)->patch(route('farmer.jobs.applications.update', [$application->farm_job_id, $application]),
            ['action' => 'accept', 'offer_id' => $first->id])
            ->assertSessionHasErrors(['offer' => 'This offer was already answered or replaced. Check the latest offer below and answer again.']);

        $this->assertSame(WageOffer::STATUS_SUPERSEDED, $first->fresh()->status);
        $this->assertSame(JobApplication::STATUS_NEGOTIATING, $application->fresh()->status);
        $this->assertSame('700.00', $application->fresh()->pendingOffer()->amount);
    }

    public function test_after_agreement_no_more_offers_can_be_made(): void
    {
        $farmer = $this->farmer();
        $worker = $this->worker();
        $application = $this->agreedApplication($farmer, $this->job($farmer), $worker);
        $accepted = $application->acceptedOffer();

        $this->actingAs($worker)->patch(route('worker.applications.update', $application),
            ['action' => 'counter', 'offer_id' => $accepted->id] + $this->wage('900'))->assertSessionHasErrors('offer');
        $this->assertSame(1, $application->offers()->count());
    }

    public function test_the_farmer_rejects_and_the_worker_withdraws_closing_the_pending_offer(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer);
        [$one, $two] = [$this->worker(), $this->worker()];

        $this->applyAlone($one, $job);
        $rejected = $this->latestApplication();
        $this->farmerSays($farmer, $rejected, 'reject')->assertSessionHasNoErrors();
        $this->assertSame([JobApplication::STATUS_REJECTED, null, $farmer->id], [$rejected->fresh()->status, $rejected->fresh()->active_slot, $rejected->fresh()->ended_by_id]);
        $this->assertSame(WageOffer::STATUS_REJECTED, $rejected->offers()->first()->status); // the worker's offer was rejected

        $this->applyAlone($two, $job);
        $withdrawn = $this->latestApplication();
        $this->workerSays($two, $withdrawn, 'withdraw')->assertSessionHasNoErrors();
        $this->assertSame(JobApplication::STATUS_WITHDRAWN, $withdrawn->fresh()->status);
        $this->assertSame(WageOffer::STATUS_WITHDRAWN, $withdrawn->offers()->first()->status); // its own author withdrew it

        // Ended is final: no answers, no second ending.
        $this->workerSays($two, $withdrawn->fresh(), 'withdraw')->assertSessionHasErrors('application');
        $this->farmerSays($farmer, $rejected->fresh(), 'accept', ['offer_id' => $rejected->offers()->first()->id])->assertSessionHasErrors('offer');
    }

    public function test_answering_needs_an_open_job_but_withdrawing_does_not(): void
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer);
        $worker = $this->worker();
        $this->applyAlone($worker, $job);
        $application = $this->latestApplication();

        $this->actingAs($farmer)->patch(route('farmer.jobs.close', $job));

        $this->farmerSays($farmer, $application, 'accept')->assertSessionHasErrors('job');
        $this->workerSays($worker, $application, 'withdraw')->assertSessionHasNoErrors();
    }

    public function test_strangers_roster_members_and_the_wrong_side_cannot_read_or_change_an_application(): void
    {
        $farmer = $this->farmer();
        [$leader, $member, $stranger] = [$this->worker(), $this->worker(), $this->worker()];
        $otherFarmer = $this->farmer();
        $otherJob = $this->job($otherFarmer);
        $this->applyAsGroup($leader, $this->groupLedBy($leader, $member), $this->job($farmer), [$member]);
        $application = $this->latestApplication();
        $offerId = $application->pendingOffer()->id;

        // Reading: the roster member may read; strangers and other farmers get 404.
        $this->actingAs($member)->get(route('worker.applications.show', $application))->assertOk()->assertSee('negotiates for it');
        $this->actingAs($stranger)->get(route('worker.applications.show', $application))->assertNotFound();
        $this->actingAs($otherFarmer)->get(route('farmer.jobs.applications.show', [$application->farm_job_id, $application]))->assertNotFound();
        $this->actingAs($otherFarmer)->get(route('farmer.jobs.applications.index', $application->farm_job_id))->assertNotFound();
        // The application under a different job's URL (tampered id) is not found either.
        $this->actingAs($otherFarmer)->get(route('farmer.jobs.applications.show', [$otherJob, $application]))->assertNotFound();

        // Changing: roster member, stranger, the leader on the farmer route, the farmer on the worker route.
        $accept = ['action' => 'accept', 'offer_id' => $offerId];
        $this->actingAs($member)->patch(route('worker.applications.update', $application), $accept)->assertNotFound();
        $this->actingAs($stranger)->patch(route('worker.applications.update', $application), ['action' => 'withdraw'])->assertNotFound();
        $this->actingAs($leader)->patch(route('farmer.jobs.applications.update', [$application->farm_job_id, $application]), $accept)->assertNotFound();
        $this->actingAs($farmer)->patch(route('worker.applications.update', $application), ['action' => 'withdraw'])->assertNotFound();
        $this->actingAs($otherFarmer)->patch(route('farmer.jobs.applications.update', [$otherJob, $application]), $accept)->assertNotFound();
        // The farmer cannot use the worker's "withdraw", nor the worker the farmer's "reject".
        $this->actingAs($farmer)->patch(route('farmer.jobs.applications.update', [$application->farm_job_id, $application]), ['action' => 'withdraw'])
            ->assertSessionHasErrors('action');

        $this->assertSame(JobApplication::STATUS_NEGOTIATING, $application->fresh()->status);
        $this->assertSame(1, $application->offers()->count());
    }
}
