<?php

namespace App\Http\Requests\WorkerBooking;

use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/** Applicant's answer (route worker.applications.update): accept, counter or withdraw. Applicant or group leader only. */
class WorkerRespondRequest extends RespondToApplicationRequest
{
    /** The policy's own answer (Response), so a stranger gets "404 Not Found" rather than "403 Forbidden". */
    public function authorize(): Response
    {
        return Gate::inspect('respondAsWorker', $this->application());
    }

    protected function endAction(): string
    {
        return 'withdraw';
    }
}
