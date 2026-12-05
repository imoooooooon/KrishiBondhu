<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** A booking (F21) is private to the farmer, the applicant or group leader, and the booked workers. Others get 404. */
class BookingPolicy
{
    public function view(User $user, Booking $booking): Response
    {
        $allowed = $user->id === $booking->farmer_id
            || $user->id === $booking->applicant_id
            || $booking->application->workers()->where('worker_id', $user->id)->exists();

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
