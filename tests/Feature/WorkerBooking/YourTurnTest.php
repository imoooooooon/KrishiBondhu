<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\FarmJob;
use App\Models\JobApplication;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** F21 "Your turn": who is told that an application waits for them, on the dashboard and in the two lists. */
class YourTurnTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    /** @return array{0: int, 1: int} [waiting for the farmer, waiting for the worker] */
    private function waiting(User $farmer, User $worker): array
    {
        return [JobApplication::query()->waitingForFarmer($farmer)->count(), JobApplication::query()->waitingForWorker($worker)->count()];
    }

    public function test_the_turn_moves_between_the_sides_until_the_booking_is_confirmed(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker()];
        $this->applyAlone($worker, $this->job($farmer));
        $application = $this->latestApplication();
        $this->assertSame([1, 0], $this->waiting($farmer, $worker));

        $this->farmerSays($farmer, $application, 'counter', $this->wage('600'));
        $this->assertSame([0, 1], $this->waiting($farmer, $worker));

        $this->workerSays($worker, $application, 'accept');
        $this->assertSame([1, 0], $this->waiting($farmer, $worker), 'an agreed wage waits for the farmer to confirm');

        $this->confirm($farmer, $application)->assertSessionHasNoErrors();
        $this->assertSame([0, 0], $this->waiting($farmer, $worker));
    }

    public function test_ended_applications_and_closed_or_past_jobs_do_not_wait_for_anyone(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker()];
        $rejected = $this->job($farmer);
        $this->applyAlone($worker, $rejected);
        $this->farmerSays($farmer, $this->latestApplication(), 'reject');

        $closed = $this->job($farmer);
        $this->applyAlone($worker, $closed);
        $closed->forceFill(['status' => FarmJob::STATUS_CLOSED])->save();
        $this->assertSame([0, 0], $this->waiting($farmer, $worker));

        $soon = $this->job($farmer);
        $this->applyAlone($worker, $soon);
        $this->farmerSays($farmer, $this->latestApplication(), 'counter', $this->wage('600'));
        $this->assertSame([0, 1], $this->waiting($farmer, $worker));
        Carbon::setTestNow($soon->work_date->copy()->addDays(2));
        $this->assertSame([0, 0], $this->waiting($farmer, $worker));
    }

    public function test_only_the_people_who_can_answer_are_told(): void
    {
        $farmer = $this->farmer();
        [$leader, $member] = [$this->worker('Leader'), $this->worker('Member')];
        $this->applyAsGroup($leader, $this->groupLedBy($leader, $member), $this->job($farmer), [$member]);
        $this->assertSame([0, 0], $this->waiting($this->farmer(), $leader), 'another farmer is not told');

        $this->farmerSays($farmer, $this->latestApplication(), 'counter', $this->wage('600'));
        $this->assertSame([0, 1], $this->waiting($farmer, $leader));
        $this->assertSame([0, 0], $this->waiting($farmer, $member), 'a roster member only reads');
    }

    public function test_the_dashboard_counts_both_sides_and_links_to_the_filtered_lists(): void
    {
        $both = User::factory()->withRoles(Role::FARMER, Role::WORKER)->create();
        $this->applyAlone($this->worker(), $this->job($both));           // waits for $both as the farmer
        $otherFarmer = $this->farmer();
        $this->applyAlone($both, $this->job($otherFarmer));
        $this->farmerSays($otherFarmer, $this->latestApplication(), 'counter', $this->wage('600')); // and as the worker

        $this->actingAs($both)->get(route('dashboard'))->assertOk()
            ->assertSee('2 job applications are waiting for you.')
            ->assertSee(route('farmer.jobs.index', ['filter' => 'your-turn']), false)
            ->assertSee(route('worker.applications.index', ['filter' => 'your-turn']), false);

        $this->actingAs($this->worker())->get(route('dashboard'))->assertOk()
            ->assertSee('Farm jobs and wages')->assertDontSee('filter=your-turn', false);
        $this->actingAs(User::factory()->withRoles(Role::BUYER)->create())->get(route('dashboard'))->assertOk()
            ->assertDontSee('Farm jobs and wages');
    }

    public function test_the_farmer_list_marks_and_filters_the_jobs_that_need_an_answer(): void
    {
        $farmer = $this->farmer();
        $needsMe = $this->job($farmer, ['title' => 'Cut the paddy']);
        $this->job($farmer, ['title' => 'Weed the garden']);
        $this->applyAlone($this->worker(), $needsMe);
        $this->applyAlone($this->worker(), $needsMe);

        $this->actingAs($farmer)->get(route('farmer.jobs.index'))->assertOk()
            ->assertSee('Weed the garden')->assertSee('Your turn (2)')->assertSee('2 applications are waiting for you')
            ->assertSee(route('farmer.jobs.applications.index', $needsMe), false);
        $this->get(route('farmer.jobs.index', ['filter' => 'your-turn']))->assertOk()
            ->assertSee('Cut the paddy')->assertDontSee('Weed the garden');
        $this->actingAs($this->farmer())->get(route('farmer.jobs.index', ['filter' => 'your-turn']))->assertOk()
            ->assertSee('Nothing is waiting for your answer')->assertDontSee('Cut the paddy');
    }

    public function test_the_worker_list_filters_to_the_counteroffers(): void
    {
        [$farmer, $worker] = [$this->farmer(), $this->worker()];
        $this->applyAlone($worker, $this->job($farmer, ['title' => 'Weed the garden']));
        $this->applyAlone($worker, $this->job($farmer, ['title' => 'Cut the paddy']));
        $this->farmerSays($farmer, $this->latestApplication(), 'counter', $this->wage('600'));

        $this->actingAs($worker)->get(route('worker.applications.index'))->assertOk()
            ->assertSee('Weed the garden')->assertSee('Cut the paddy')->assertSee('Your turn (1)');
        $this->get(route('worker.applications.index', ['filter' => 'your-turn']))->assertOk()
            ->assertSee('Cut the paddy')->assertDontSee('Weed the garden');
    }

    public function test_the_new_texts_are_in_bangla(): void
    {
        $farmer = $this->farmer();
        $farmer->forceFill(['locale' => 'bn'])->save();
        $this->applyAlone($this->worker(), $this->job($farmer));

        $this->actingAs($farmer)->get(route('dashboard'))->assertOk()
            ->assertSee('কৃষি কাজ ও মজুরি')->assertSee('কাজের ১টি আবেদন আপনার অপেক্ষায় আছে।');
        $this->get(route('farmer.jobs.index'))->assertOk()->assertSee('আপনার পালা (১)')->assertSee('১টি আবেদন আপনার অপেক্ষায় আছে');
    }
}
