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
        return $booking->involves($user) ? Response::allow() : Response::denyAsNotFound();
    }

    /** Cancel, report finished work or confirm it: the farmer or the applicant. Other booked workers only read (403). */
    public function manage(User $user, Booking $booking): Response
    {
        return match (true) {
            $booking->sideOf($user) !== null => Response::allow(),
            $booking->involves($user) => Response::deny(__('Only the farmer and the applicant can change this booking.')),
            default => Response::denyAsNotFound(),
        };
    }
}
