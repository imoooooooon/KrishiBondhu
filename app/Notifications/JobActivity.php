<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\JobApplication;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;

/** Synchronous database delivery keeps each alert in the same transaction as the change. */
class JobActivity extends Notification
{
    public function __construct(
        private string $event,
        private string $context,
        private string $route,
        private array $parameters,
    ) {}

    public function via(User $recipient): array
    {
        return ['database'];
    }

    // Store the event key so changing language also translates older notifications.
    public function toDatabase(User $recipient): array
    {
        return [
            // Laravel stores created_at to the second. Keep the order of rapid changes within it.
            'sent_at' => now()->format('U.u'),
            'event' => $this->event,
            'context' => $this->context,
            'route' => $this->route,
            'parameters' => $this->parameters,
        ];
    }

    /** Only the applicant (or leader) and farmer negotiate. */
    public static function application(JobApplication $application, User $actor, string $event): void
    {
        $job = $application->job;
        $toFarmer = $actor->id === $application->applicant_id;
        $recipient = $toFarmer ? $job->farmer : $application->applicant;
        $recipient->notify(new self(
            $event,
            $job->title.' · '.$application->reference(),
            $toFarmer ? 'farmer.jobs.applications.show' : 'worker.applications.show',
            $toFarmer ? [$job->id, $application->id] : [$application->id],
        ));
    }

    /** The booked roster also needs confirmation and cancellation, even if the group later changes. */
    public static function booking(Booking $booking, User $actor, string $event): void
    {
        $ids = [$booking->farmer_id, $booking->applicant_id];
        if ($booking->group_name !== null && in_array($event, ['confirmed', 'cancelled', 'completed'], true)) {
            $ids = array_merge($ids, $booking->application->workers()->pluck('worker_id')->all());
        }

        $recipients = User::whereKey($ids)->whereKeyNot($actor->id)->get();
        Notifications::send($recipients, new self(
            $event, $booking->job->title.' · '.$booking->reference(), 'bookings.show', [$booking->id],
        ));
    }

    /** Never put complaint text, names or job details in a preview. */
    public static function submitted(Complaint $complaint): void
    {
        $admins = User::with('roles')->whereHas('roles', fn (Builder $roles) => $roles->where('slug', Role::ADMIN))->get();
        $eligible = $admins->filter(fn (User $admin) => $admin->can('handle', $complaint));
        Notifications::send($eligible, new self('submitted', $complaint->reference(), 'admin.complaints.show', [$complaint->id]));
    }

    public static function answered(Complaint $complaint, bool $statusChanged): void
    {
        $complaint->complainant->notify(new self(
            $statusChanged ? $complaint->status : 'response', $complaint->reference(), 'complaints.show', [$complaint->id],
        ));
    }

    /** Recheck access when an admin later joins the job or loses the admin role. */
    public static function inbox(User $user): MorphMany
    {
        return $user->notifications()->where('type', self::class)
            ->where(function (Builder $visible) use ($user) {
                $reviewable = Complaint::handleableBy($user)->select('id')
                    ->whereExists($user->roles()->where('slug', Role::ADMIN)->select('roles.id')->toBase());

                $visible->where('data->route', '!=', 'admin.complaints.show')
                    ->orWhereIn('data->parameters[0]', $reviewable);
            })->orderByDesc('data->sent_at')->orderByDesc('id');
    }
}
