<?php

namespace App\Services;

use App\Exceptions\BreedingCheckException;
use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\User;
use App\Policies\CattleAgentPermissionPolicy;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/** F7 form orchestration. Never expose the raw F9 pedigree or accept a client-provided digest. */
class InseminationReviewFlow
{
    public function __construct(
        private readonly InseminationRecordService $records,
        private readonly InseminationCorrectionService $corrections,
        private readonly CattleAgentPermissionPolicy $policy,
    ) {}

    /** Return a review for the form, retaining only the allowed draft fields. No write occurs. */
    public function review(User $actor, Cattle $cow, array $input, Session $session, ?InseminationRecord $record = null): array
    {
        $this->authorize($actor, $cow, $record);
        $data = Validator::make($input, ['sire_reference' => ['required', 'string', 'max:120']])->validate();
        $review = $this->records->preview($actor, $cow, $data['sire_reference'], $session);

        return [
            'record' => null,
            'review' => $review,
            'draft' => Arr::only($input, ['service_date', 'sire_reference', 'cost', 'notes', 'submission_token', 'version', 'reason']),
            'message' => null,
        ];
    }

    /** A stale or unacknowledged check returns a fresh review; the form must ask again. */
    public function submit(User $actor, Cattle $cow, array $input, Session $session, ?InseminationRecord $record = null): array
    {
        $this->authorize($actor, $cow, $record);
        try {
            $saved = $record === null
                ? $this->records->create($actor, $cow, $input, $session)
                : $this->corrections->correct($actor, $record, $input, $session);

            return ['record' => $saved, 'review' => null, 'draft' => [], 'message' => null];
        } catch (BreedingCheckException $exception) {
            // The transaction rolled back. Re-authorize and re-run a private, agent-safe preview.
            $result = $this->review($actor, $cow, $input, $session, $record);
            $result['message'] = $exception->getMessage();

            return $result;
        }
    }

    private function authorize(User $actor, Cattle $cow, ?InseminationRecord $record): void
    {
        $this->policy->recordService($actor, $cow->fresh())->authorize();
        if ($record !== null) {
            abort_unless($record->cattle_id === $cow->id && $record->agent_id === $actor->id, 404);
        }
    }
}
