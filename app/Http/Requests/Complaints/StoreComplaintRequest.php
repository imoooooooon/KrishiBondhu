<?php

namespace App\Http\Requests\Complaints;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\FarmJob;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Submit a complaint (route complaints.store). The form names its job (job_id) or its booking (booking_id).
 * The job of a booking is always taken from the booking itself; a job_id sent with it must be that same job, or the
 * request is refused like any other link the person has no part in ("404 Not Found").
 * complainant, status, version and responses are never read from the form.
 */
class StoreComplaintRequest extends FormRequest
{
    /** @var array{0: ?FarmJob, 1: ?Booking}|null */
    private ?array $context = null;

    /** The policy's own answer (Response), so someone with no part in the job gets "404 Not Found". */
    public function authorize(): Response
    {
        [$job, $booking] = $this->context();

        return $job === null ? Response::denyAsNotFound() : Gate::inspect('create', [Complaint::class, $job, $booking]);
    }

    public function rules(): array
    {
        return [
            'job_id' => ['nullable', 'integer'],
            'booking_id' => ['nullable', 'integer'],
            'subject' => ['required', 'string', 'max:'.Complaint::SUBJECT_MAX],
            'description' => ['required', 'string', 'max:'.Complaint::TEXT_MAX],
            'submission_token' => ['required', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'submission_token.required' => __('This form has expired. Open “Report a problem” again.'),
            'submission_token.uuid' => __('This form has expired. Open “Report a problem” again.'),
        ];
    }

    public function attributes(): array
    {
        return ['subject' => __('subject'), 'description' => __('description')];
    }

    /** @return array{0: ?FarmJob, 1: ?Booking} the job and (for a booking complaint) the booking */
    public function context(): array
    {
        return $this->context ??= self::resolveContext($this->input('job_id'), $this->input('booking_id'));
    }

    /**
     * Find the job and booking named by a form or a link (?job= or ?booking=). Nothing is trusted yet: the caller
     * still asks ComplaintPolicy::create. A booking number that does not exist gives no job at all, so it is never
     * silently turned into a job complaint.
     *
     * @return array{0: ?FarmJob, 1: ?Booking}
     */
    public static function resolveContext(mixed $jobId, mixed $bookingId): array
    {
        $jobId = filter_var($jobId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $bookingId = filter_var($bookingId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

        if ($bookingId !== null) {
            $booking = Booking::find($bookingId);

            return $booking === null ? [null, null] : [$jobId !== null ? FarmJob::find($jobId) : $booking->job, $booking];
        }

        return [$jobId !== null ? FarmJob::find($jobId) : null, null];
    }
}
