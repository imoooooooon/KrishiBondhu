<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\ComplaintUpdate;
use App\Models\FarmJob;
use App\Models\User;
use App\Notifications\JobActivity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The F22 business rules: saving a complaint and an administrator's update, each with its history row, in one
 * transaction. Who may call these is decided first by ComplaintPolicy (in the form requests).
 */
class ComplaintService
{
    /**
     * Save a complaint about $job, or about $booking (which must belong to $job; the policy checked this).
     * The complainant is the signed-in user, never a form field. The same form sent twice (double click, or the
     * browser resending it) returns the complaint already saved instead of making a second one.
     *
     * @return array{0: Complaint, 1: bool} the complaint, and whether this request created it
     */
    public function submit(User $complainant, FarmJob $job, ?Booking $booking, string $subject, string $description, string $submissionToken): array
    {
        try {
            return DB::transaction(function () use ($complainant, $job, $booking, $subject, $description, $submissionToken) {
                if ($existing = $this->findByToken($complainant, $submissionToken)) {
                    return [$existing, false];
                }

                $complaint = new Complaint;
                $complaint->complainant_id = $complainant->id;
                $complaint->complainant_role = $complainant->id === $job->farmer_id ? Complaint::ROLE_FARMER : Complaint::ROLE_WORKER;
                $complaint->farm_job_id = $job->id;
                $complaint->booking_id = $booking?->id;
                $complaint->subject = $subject;
                $complaint->description = $description;
                $complaint->status = Complaint::STATUS_SUBMITTED;
                $complaint->submission_token = $submissionToken;
                $complaint->save();

                $this->record($complaint, $complainant, null, Complaint::STATUS_SUBMITTED, null);

                JobActivity::submitted($complaint);

                return [$complaint, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two copies of the same form arrived at the same moment: the unique key let only one in.
            if ($winner = $this->findByToken($complainant, $submissionToken)) {
                return [$winner, false];
            }

            throw $e;
        }
    }

    /**
     * An administrator's response and/or status change. $version is the complaint version the administrator's form
     * was opened at. The row is locked first, so two administrators submitting at the same moment take turns; the
     * second then sees a newer version and is refused, and the first one's response stays exactly as saved.
     */
    public function respond(User $admin, Complaint $complaint, int $version, string $status, ?string $response): Complaint
    {
        return DB::transaction(function () use ($admin, $complaint, $version, $status, $response) {
            /** @var Complaint $locked */
            $locked = Complaint::query()->whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            if ($locked->version !== $version) {
                $this->fail('version', __('This complaint changed after you opened it. Nothing was saved. Read the latest update below, then answer again.'));
            }
            if (! in_array($status, $locked->nextStatuses(), true)) {
                $this->fail('status', $locked->isResolved()
                    ? __('This complaint is already resolved. Its history is final.')
                    : __('A complaint that is :current cannot be moved to :new.', [
                        'current' => $locked->statusLabel(), 'new' => Complaint::labelFor($status),
                    ]));
            }

            $response = $response !== null && trim($response) !== '' ? $response : null;
            if ($status === Complaint::STATUS_RESOLVED && $response === null) {
                $this->fail('response', __('Explain the outcome to the complainant before marking the complaint resolved.'));
            }
            if ($status === $locked->status && $response === null) {
                $this->fail('response', __('Write a response, or choose a different status.'));
            }

            $this->record($locked, $admin, $locked->status, $status, $response);

            $locked->status = $status;
            $locked->version = $locked->version + 1;
            if ($status === Complaint::STATUS_RESOLVED) {
                $locked->resolved_at = now();
            }
            $locked->save();
            JobActivity::answered($locked, $locked->wasChanged('status'));

            return $locked;
        });
    }

    private function record(Complaint $complaint, User $actor, ?string $from, string $to, ?string $response): void
    {
        $update = new ComplaintUpdate;
        $update->complaint_id = $complaint->id;
        $update->actor_id = $actor->id;
        $update->from_status = $from;
        $update->to_status = $to;
        $update->response = $response;
        $update->created_at = now();
        $update->save();
    }

    private function findByToken(User $complainant, string $token): ?Complaint
    {
        return Complaint::query()->where('complainant_id', $complainant->id)->where('submission_token', $token)->first();
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
