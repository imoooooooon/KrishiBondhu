<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\JobActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobActivityTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    private function events(User $user): array
    {
        return $user->notifications()->get()->pluck('data.event')->sort()->values()->all();
    }

    public function test_only_the_other_party_receives_each_offer_and_retries_do_not_duplicate_it(): void
    {
        $job = $this->job($farmer = $this->farmer());
        $this->applyAlone($worker = $this->worker(), $job)->assertSessionHasNoErrors();
        $this->applyAlone($worker, $job)->assertSessionHasErrors();
        $application = $this->latestApplication();
        $this->assertSame(['applied'], $this->events($farmer));
        $this->assertSame([], $this->events($worker));

        $this->farmerSays($farmer, $application, 'counter', $this->wage('650'))->assertSessionHasNoErrors();
        $this->workerSays($worker, $application->fresh(), 'counter', $this->wage('675'))->assertSessionHasNoErrors();
        $this->farmerSays($farmer, $application->fresh(), 'counter', $this->wage('670'))->assertSessionHasNoErrors();
        $this->workerSays($worker, $application->fresh(), 'accept')->assertSessionHasNoErrors();
        $this->assertSame(['agreed', 'applied', 'countered'], $this->events($farmer));
        $this->assertSame(['countered', 'countered'], $this->events($worker));
    }

    public function test_rejection_and_withdrawal_go_to_the_correct_recipient(): void
    {
        $job = $this->job($farmer = $this->farmer());
        $this->applyAlone($worker = $this->worker(), $job);
        $this->workerSays($worker, $this->latestApplication(), 'withdraw')->assertSessionHasNoErrors();
        $this->applyAlone($worker, $job);
        $this->farmerSays($farmer, $this->latestApplication(), 'reject')->assertSessionHasNoErrors();
        $this->assertSame(['applied', 'applied', 'withdrawn'], $this->events($farmer));
        $this->assertSame(['rejected'], $this->events($worker));
    }

    public function test_group_members_get_booking_changes_but_only_the_leader_negotiates(): void
    {
        $job = $this->job($farmer = $this->farmer());
        $group = $this->groupLedBy($leader = $this->worker(), $member = $this->worker(), $other = $this->worker());
        $this->applyAsGroup($leader, $group, $job, [$member])->assertSessionHasNoErrors();
        $application = $this->latestApplication();
        $this->farmerSays($farmer, $application, 'accept')->assertSessionHasNoErrors();
        $this->confirm($farmer, $application)->assertSessionHasNoErrors();
        $this->actingAs($leader)->post(route('bookings.cancel', Booking::sole()), ['cancel_reason' => 'Weather changed.'])->assertSessionHasNoErrors();

        $this->assertSame(['cancelled', 'group_applied'], $this->events($farmer));
        $this->assertSame(['agreed', 'confirmed'], $this->events($leader));
        $this->assertSame(['cancelled', 'confirmed'], $this->events($member));
        $this->assertSame([], $this->events($other));
    }

    public function test_work_report_and_confirmation_go_to_the_other_side(): void
    {
        $booking = $this->booking($farmer = $this->farmer(), $worker = $this->worker());
        $this->travelTo($booking->work_date->copy()->addHours(12));
        $this->actingAs($worker)->post(route('bookings.completion.store', $booking))->assertSessionHasNoErrors();
        $this->actingAs($farmer)->patch(route('bookings.completion.update', $booking))->assertSessionHasNoErrors();
        $this->assertSame(['applied', 'reported'], $this->events($farmer));
        $this->assertSame(['agreed', 'completed', 'confirmed'], $this->events($worker));
    }

    public function test_private_history_links_to_the_right_side_and_translates_at_read_time(): void
    {
        $job = $this->job($farmer = $this->farmer(), ['title' => 'Harvest rice']);
        $this->applyAlone($worker = $this->worker(), $job);
        $application = $this->latestApplication();
        $this->actingAs($farmer)->get(route('farmer.jobs.index'))->assertOk()
            ->assertSee('A worker applied for your job.')
            ->assertSee('popovertarget="job-alerts"', false);
        $alert = $farmer->notifications()->sole();
        $this->patch(route('notifications.read', $alert), ['open' => 1])
            ->assertRedirect(route('farmer.jobs.applications.show', [$job, $application]));
        $this->assertTrue($alert->fresh()->read());
        $this->actingAs($this->farmer())->get(route('farmer.jobs.index'))->assertOk()
            ->assertDontSee('Harvest rice')->assertDontSee('A worker applied for your job.');
        $this->farmerSays($farmer, $application, 'counter', $this->wage('650'));
        $worker->update(['locale' => 'bn']);
        $this->actingAs($worker)->get(route('worker.applications.index'))->assertOk()
            ->assertSee('আপনি মজুরির নতুন প্রস্তাব পেয়েছেন।')
            ->assertSee(route('notifications.read', $worker->notifications()->sole()), false);
        $this->patch(route('notifications.read', $worker->notifications()->sole()), ['open' => 1])
            ->assertRedirect(route('worker.applications.show', $application));
    }

    public function test_read_actions_and_bell_badges_are_private_to_the_recipient(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->post(route('notifications.read-all'))->assertRedirect(route('login'));
        $this->patch(route('notifications.read', 'unknown'))->assertRedirect(route('login'));

        $booking = $this->booking($farmer = $this->farmer(), $worker = $this->worker());
        $alert = $farmer->notifications()->sole();
        $this->actingAs($worker)->patch(route('notifications.read', $alert))->assertNotFound();
        $this->get(route('notifications.index'))->assertOk()->assertSee('Notifications (2)');
        $this->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $worker->unreadNotifications()->count());
        $this->assertTrue($alert->fresh()->unread());
        $this->actingAs($farmer)->from(route('notifications.index'))->patch(route('notifications.read', $alert))
            ->assertRedirect(route('notifications.index'));
        $this->assertTrue($alert->fresh()->read());
        $this->assertSame(0, $farmer->unreadNotifications()->count());

        $confirmation = $worker->notifications()->get()->firstWhere('data.event', 'confirmed');
        $this->actingAs($worker)->patch(route('notifications.read', $confirmation), ['open' => 1])
            ->assertRedirect(route('bookings.show', $booking));
    }

    public function test_a_confirmation_appears_above_an_offer_received_in_the_same_second(): void
    {
        $start = now()->startOfSecond();
        $this->travelTo($start);
        $job = $this->job($farmer = $this->farmer());
        $application = $this->agreedApplication($farmer, $job, $worker = $this->worker());
        // Force the earlier alert to sort first if the implementation relies only on random UUIDs.
        $worker->notifications()->update(['id' => 'ffffffff-ffff-4fff-bfff-ffffffffffff']);
        $this->travelTo($start->copy()->addMilliseconds(100));
        $this->confirm($farmer, $application)->assertSessionHasNoErrors();

        $this->actingAs($worker)->get(route('notifications.index'))->assertOk()
            ->assertSeeInOrder(['The farmer confirmed your booking.', 'The other side accepted your wage offer.']);
        $this->assertSame('confirmed', JobActivity::inbox($worker)->first()->data['event']);
    }

    public function test_the_bell_previews_five_and_the_center_paginates_the_full_history(): void
    {
        $farmer = $this->farmer();
        $worker = $this->worker();
        for ($i = 1; $i <= 11; $i++) {
            $this->travel(7)->seconds();
            $this->applyAlone($worker, $this->job($farmer, ['title' => 'Job number '.$i.'.']))->assertSessionHasNoErrors();
        }

        $this->actingAs($farmer)->get(route('dashboard'))->assertOk()->assertSee('Notifications (11)')
            ->assertSeeInOrder(['Job number 11.', 'Job number 7.'])->assertDontSee('Job number 6.');
        $this->get(route('notifications.index'))->assertOk()->assertSee('Job number 2.')->assertDontSee('Job number 1.');
        $this->get(route('notifications.index', ['updates' => 2]))->assertOk()->assertSee('Job number 1.');
    }
}
