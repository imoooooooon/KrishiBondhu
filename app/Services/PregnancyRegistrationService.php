<?php

namespace App\Services;

use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\PregnancyRecord;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** F10: persist a validated pregnancy registration under the existing herd lock. */
class PregnancyRegistrationService
{
    public function __construct(private readonly LineageService $lineage) {}

    /** @param  array  $data Validated input from StorePregnancyRecordRequest. */
    public function register(User $actor, Cattle $cattle, array $data): PregnancyRecord
    {
        Gate::forUser($actor)->authorize('create', [PregnancyRecord::class, $cattle]);

        return DB::transaction(function () use ($actor, $cattle, $data) {
            // F6/F7/F8 lock order: herd owner first, then the animal.
            $this->lineage->lockHerd($cattle->farmer_id);
            $locked = Cattle::query()->whereKey($cattle->id)->lockForUpdate()->firstOrFail();

            Gate::forUser($actor)->authorize('create', [PregnancyRecord::class, $locked]);

            if ($locked->sex !== 'female') {
                throw ValidationException::withMessages(['cattle_id' => __('Pregnancy records can only be added for female cattle.')]);
            }

            if (in_array($data['status'], PregnancyRecord::ACTIVE_STATUSES, true)) {
                $existing = $locked->pregnancyRecords()
                    ->whereIn('status', PregnancyRecord::ACTIVE_STATUSES)
                    ->lockForUpdate()->first(['id']);

                if ($existing !== null) {
                    throw ValidationException::withMessages(['status' => __('This animal already has an active pregnancy record.')]);
                }
            }

            $inseminationId = $data['insemination_record_id'] ?? null;
            if ($inseminationId !== null && InseminationRecord::query()
                ->whereKey($inseminationId)->where('cattle_id', $locked->id)
                ->lockForUpdate()->first(['id']) === null) {
                throw ValidationException::withMessages(['insemination_record_id' => __('Select an insemination record belonging to this animal.')]);
            }

            $record = new PregnancyRecord;
            $record->forceFill([
                'cattle_id' => $locked->id,
                'insemination_record_id' => $inseminationId,
                'checked_on' => $data['checked_on'],
                'status' => $data['status'],
                'expected_calving_on' => $data['expected_calving_on'] ?? null,
                'next_check_on' => $data['next_check_on'] ?? null,
                'actual_calving_on' => null,
                'notes' => $data['notes'] ?? null,
                'version' => 1,
            ])->save();

            if ($record->isActive() && $record->next_check_on !== null) {
                $reminder = new Reminder([
                    'title' => __('Pregnancy checkup: :animal', ['animal' => $locked->title()]),
                    'remind_on' => $record->next_check_on,
                ]);
                $reminder->user_id = $locked->farmer_id;
                $reminder->source_event = 'pregnancy_checkup';
                $record->reminders()->save($reminder);
            }

            if ($record->isConfirmed() && $record->expected_calving_on !== null) {
                $reminder = new Reminder([
                    'title' => __('Expected calving: :animal', ['animal' => $locked->title()]),
                    'remind_on' => $record->expected_calving_on,
                ]);
                $reminder->user_id = $locked->farmer_id;
                $reminder->source_event = 'pregnancy_calving';
                $record->reminders()->save($reminder);
            }

            return $record;
        });
    }
}
