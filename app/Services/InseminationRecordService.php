<?php

namespace App\Services;

use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\User;
use App\Policies\CattleAgentPermissionPolicy;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** F7: create a service only after the agent has reviewed the existing F9 check. */
class InseminationRecordService
{
    public function __construct(
        private readonly LineageService $lineage,
        private readonly CattleAgentPermissionPolicy $policy,
        private readonly BreedingCheckService $breeding,
    ) {}

    /** @return array{summary: array, token: string} */
    public function preview(User $actor, Cattle $cow, string $reference, Session $session): array
    {
        $cow = $cow->fresh();
        $this->policy->recordService($actor, $cow)->authorize();
        $reference = $this->reference($reference);
        $result = $this->breeding->assess($cow, $reference);

        return [
            'summary' => $this->breeding->summaryFor($result, owner: false),
            'token' => $this->breeding->rememberReview($session, $actor, $result, $reference),
        ];
    }

    public function create(User $actor, Cattle $cow, array $input, Session $session): InseminationRecord
    {
        $this->policy->recordService($actor, $cow)->authorize();
        $data = Validator::make($input, [
            'service_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
            'sire_reference' => ['required', 'string', 'max:120'],
            'cost' => ['required', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'submission_token' => ['required', 'uuid'],
            'review_token' => ['nullable', 'uuid'],
            'acknowledged' => ['sometimes', 'boolean'],
        ])->validate();
        $reference = $this->reference($data['sire_reference']);

        return DB::transaction(function () use ($actor, $cow, $data, $reference, $session) {
            // Same lock order as F8 and the T1 permission service: owner, then cow.
            $this->lineage->lockHerd($cow->farmer_id);
            $locked = Cattle::query()->whereKey($cow->id)->lockForUpdate()->firstOrFail();
            $this->policy->recordService($actor, $locked)->authorize();

            $existing = InseminationRecord::query()->where('cattle_id', $locked->id)
                ->where('agent_id', $actor->id)->where('submission_token', $data['submission_token'])->first();
            if ($existing !== null) {
                return $existing;
            }
            if ($locked->birth_date !== null && $data['service_date'] < $locked->birth_date->toDateString()) {
                throw ValidationException::withMessages(['service_date' => __('The service date cannot be before the cow’s birth date.')]);
            }

            $digest = $this->breeding->reviewedDigest($session, $actor, $data['review_token'] ?? null, $locked, $reference);
            $summary = $this->breeding->confirmForRecording($actor, $locked, $reference, $digest, (bool) ($data['acknowledged'] ?? false));

            $record = new InseminationRecord;
            $record->forceFill([
                'cattle_id' => $locked->id,
                'agent_id' => $actor->id,
                'agent_name' => $actor->fresh()->name,
                'service_date' => $data['service_date'],
                'sire_reference' => $reference,
                'cost' => $data['cost'],
                'notes' => $data['notes'] ?? null,
                'submission_token' => $data['submission_token'],
                'breeding_check' => $summary,
                'version' => 1,
            ])->save();

            return $record->refresh();
        });
    }

    private function reference(string $value): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 120) {
            throw ValidationException::withMessages(['sire_reference' => __('Enter a bull or semen reference.')]);
        }

        return $value;
    }
}
