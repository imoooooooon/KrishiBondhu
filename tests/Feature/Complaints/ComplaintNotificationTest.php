<?php

namespace Tests\Feature\Complaints;

use App\Models\Complaint;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComplaintNotificationTest extends TestCase
{
    use ComplaintHelpers, RefreshDatabase;

    public function test_private_alerts_exclude_all_participants_and_retries(): void
    {
        $reviewer = $this->admin();
        $farmer = $this->admin(Role::FARMER);
        $worker = $this->admin(Role::WORKER);
        $job = $this->job($farmer);
        $this->applyAlone($worker, $job)->assertSessionHasNoErrors();
        $form = ['submission_token' => (string) Str::uuid()];
        $this->complain($worker, ['job_id' => $job->id], $form)->assertSessionHasNoErrors();
        $this->complain($worker, ['job_id' => $job->id], $form)->assertSessionHasNoErrors();
        $complaint = Complaint::sole();
        $alert = $reviewer->notifications()->sole();
        $this->assertSame('submitted', $alert->data['event']);
        $this->assertSame('applied', $farmer->notifications()->sole()->data['event']);
        $this->assertSame(0, $worker->notifications()->count());
        $this->actingAs($reviewer)->get(route('notifications.index'))->assertOk()
            ->assertSee('A new job complaint needs review.')->assertDontSee($complaint->subject)
            ->assertDontSee($complaint->description)->assertDontSee($job->title);
        $this->patch(route('notifications.read', $alert), ['open' => 1])
            ->assertRedirect(route('admin.complaints.show', $complaint));
        $this->adminUpdates($reviewer, $complaint, 'under_review', null)->assertSessionHasNoErrors();
        $this->adminUpdates($reviewer, $complaint, 'under_review', 'Checking the evidence')->assertSessionHasNoErrors();
        $this->adminUpdates($reviewer, $complaint, 'resolved', 'Private decision')->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['under_review', 'response', 'resolved'], $worker->notifications()->get()->pluck('data.event')->all());
        $this->actingAs($worker)->get(route('notifications.index'))->assertOk()
            ->assertSee('Your complaint was resolved.')->assertDontSee('Private decision');
        $this->patch(route('notifications.read', $worker->notifications()->first()), ['open' => 1])
            ->assertRedirect(route('complaints.show', $complaint));
    }

    public function test_review_alert_disappears_if_the_reviewer_joins_the_job_or_loses_the_role(): void
    {
        $reviewer = $this->admin(Role::WORKER);
        $former = $this->admin();
        $job = $this->job($farmer = $this->farmer());
        $this->complaintAbout($farmer, $job);
        $this->applyAlone($reviewer, $job)->assertSessionHasNoErrors();
        $former->roles()->detach();
        foreach ([$reviewer, $former->fresh()] as $user) {
            $alert = $user->notifications()->sole();
            $this->actingAs($user)->get(route('notifications.index'))->assertOk()
                ->assertDontSee('A new job complaint needs review.')->assertDontSee('Notifications (1)');
            $this->patch(route('notifications.read', $alert), ['open' => 1])->assertNotFound();
            $this->post(route('notifications.read-all'))->assertRedirect();
            $this->assertTrue($alert->fresh()->unread());
        }
    }
}
