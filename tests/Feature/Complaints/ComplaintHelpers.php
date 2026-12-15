<?php

namespace Tests\Feature\Complaints;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\FarmJob;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\WorkerBooking\WorkerBookingHelpers;

/** Shared set-up for the F22 tests. Bookings are made through the real F21 routes (WorkerBookingHelpers). */
trait ComplaintHelpers
{
    use WorkerBookingHelpers;

    protected function admin(string ...$moreRoles): User
    {
        return User::factory()->withRoles(Role::ADMIN, ...$moreRoles)->create(['name' => 'Reviewer Nasima']);
    }

    /** A farmer, their job, a worker, and the worker's confirmed booking on it. */
    protected function booked(): array
    {
        $farmer = $this->farmer();
        $job = $this->job($farmer);
        $worker = $this->worker('Rafiq');
        $this->confirm($farmer, $this->agreedApplication($farmer, $job, $worker))->assertSessionHasNoErrors();

        return [$farmer, $job, $worker, Booking::query()->latest('id')->firstOrFail()];
    }

    /** POST complaints.store about a job ($about = ['job_id' => ..]) or a booking (['booking_id' => ..]). */
    protected function complain(User $user, array $about, array $form = []): TestResponse
    {
        return $this->actingAs($user)->post(route('complaints.store'), array_merge($about, [
            'subject' => 'Wage not paid in full',
            'description' => 'Only half of the agreed wage was paid at the end of the day.',
            'submission_token' => (string) Str::uuid(),
        ], $form));
    }

    protected function complaintAbout(User $user, FarmJob $job, ?Booking $booking = null): Complaint
    {
        $this->complain($user, $booking ? ['booking_id' => $booking->id] : ['job_id' => $job->id])->assertSessionHasNoErrors();

        return Complaint::query()->latest('id')->firstOrFail();
    }

    /** PATCH admin.complaints.update with the complaint's current version unless one is given. */
    protected function adminUpdates(User $admin, Complaint $complaint, string $status, ?string $response, ?int $version = null): TestResponse
    {
        return $this->actingAs($admin)
            ->from(route('admin.complaints.show', $complaint))
            ->patch(route('admin.complaints.update', $complaint), [
                'version' => $version ?? $complaint->fresh()->version,
                'status' => $status,
                'response' => $response,
            ]);
    }
}
