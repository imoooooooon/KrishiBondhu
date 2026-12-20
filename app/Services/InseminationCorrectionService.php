<?php

namespace App\Services;

use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\InseminationRevision;
use App\Models\User;
use App\Policies\CattleAgentPermissionPolicy;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** F7: correct an existing service without erasing its previous values or F9 result. */
class InseminationCorrectionService
{
    public function __construct(
        private readonly LineageService $lineage,
        private readonly CattleAgentPermissionPolicy $policy,
        private readonly BreedingCheckService $breeding,
    ) {}

    public function correct(User $actor, InseminationRecord $record, array $input, Session $session): InseminationRecord
    {
        $cow = $record->cattle;
        $this->policy->recordService($actor, $cow)->authorize();
        abort_unless($record->agent_id === $actor->id, 404);

        $data = Validator::make($input, [
            'version' => ['required', 'integer', 'min:1'],
            'service_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
            'sire_reference' => ['required', 'string', 'max:120'],
            'cost' => ['required', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reason' => ['required', 'string', 'max:500'],
            'review_token' => ['nullable', 'uuid'],
            'acknowledged' => ['sometimes', 'boolean'],
        ])->validate();
        $reference = trim($data['sire_reference']);
        $reason = trim($data['reason']);
        if ($reference === '' || $reason === '') {
            throw ValidationException::withMessages(['reason' => __('Enter a sire reference and a correction reason.')]);
        }

        return DB::transaction(function () use ($actor, $cow, $record, $data, $reference, $reason, $session) {
            $this->lineage->lockHerd($cow->farmer_id);
            $lockedCow = Cattle::query()->whereKey($cow->id)->lockForUpdate()->firstOrFail();
            $this->policy->recordService($actor, $lockedCow)->authorize();
            $locked = InseminationRecord::query()->whereKey($record->id)->where('cattle_id', $lockedCow->id)
                ->where('agent_id', $actor->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => __('This record has changed. Reopen it before correcting.')]);
            }
            if ($lockedCow->birth_date !== null && $data['service_date'] < $lockedCow->birth_date->toDateString()) {
                throw ValidationException::withMessages(['service_date' => __('The service date cannot be before the cow’s birth date.')]);
            }

            $summary = $locked->breeding_check;
            if ($reference !== $locked->sire_reference) {
                $digest = $this->breeding->reviewedDigest($session, $actor, $data['review_token'] ?? null, $lockedCow, $reference);
                $summary = $this->breeding->confirmForRecording($actor, $lockedCow, $reference, $digest, (bool) ($data['acknowledged'] ?? false));
            }

            $snapshot = [
                'service_date' => $locked->service_date->toDateString(),
                'sire_reference' => $locked->sire_reference,
                'cost' => $locked->cost,
                'notes' => $locked->notes,
                'agent_name' => $locked->agent_name,
                'agent_id' => $locked->agent_id,
                'breeding_check' => $locked->breeding_check,
                'updated_at' => $locked->updated_at->toIso8601String(),
            ];
            $locked->forceFill([
                'service_date' => $data['service_date'],
                'sire_reference' => $reference,
                'cost' => $data['cost'],
                'notes' => $data['notes'] ?? null,
                'breeding_check' => $summary,
            ]);
            if (! $locked->isDirty()) {
                return $locked;
            }

            (new InseminationRevision)->forceFill([
                'insemination_record_id' => $locked->id,
                'corrected_by' => $actor->id,
                'version' => $locked->version,
                'snapshot' => $snapshot,
                'reason' => $reason,
            ])->save();
            $locked->forceFill(['version' => $locked->version + 1])->save();

            return $locked->refresh();
        });
    }
}
