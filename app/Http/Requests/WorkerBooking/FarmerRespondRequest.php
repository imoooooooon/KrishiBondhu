<?php

namespace App\Http\Requests\WorkerBooking;

use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/** Farmer's answer (route farmer.jobs.applications.update): accept, counter or reject. Job owner only. */
class FarmerRespondRequest extends RespondToApplicationRequest
{
    /** The policy's own answer (Response), so a stranger gets "404 Not Found" rather than "403 Forbidden". */
    public function authorize(): Response
    {
        return Gate::inspect('respondAsFarmer', $this->application());
    }

    protected function endAction(): string
    {
        return 'reject';
    }
}
