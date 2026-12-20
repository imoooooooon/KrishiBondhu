<?php

namespace Tests\Feature;

use App\Models\Reminder;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationReminderRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_bell_opens_only_the_signed_in_users_reminders(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $farmer = User::factory()->withRoles(Role::FARMER)->create();
        $other = User::factory()->withRoles(Role::FARMER)->create();
        foreach ([$farmer->id => 'Private reminder one', $other->id => 'Private reminder two'] as $owner => $title) {
            $reminder = new Reminder(['title' => $title, 'remind_on' => now()->toDateString()]);
            $reminder->user_id = $owner;
            $reminder->save();
        }

        $this->actingAs($farmer)->get(route('notifications.index'))->assertOk()
            ->assertViewIs('reminders.index')->assertSee('Private reminder one')->assertDontSee('Private reminder two');
    }

    public function test_non_farmer_can_open_reminder_center_without_treatment_links(): void
    {
        $buyer = User::factory()->withRoles(Role::BUYER)->create();
        $this->actingAs($buyer)->get(route('notifications.index'))->assertOk()
            ->assertViewIs('reminders.index')->assertDontSee(route('treatments.index'));
    }
}
