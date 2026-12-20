<?php

namespace App\Services;

use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\PregnancyRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** F10: apply validated edits without overwriting a concurrent change. */
class PregnancyUpdateService
{
    public function __construct(private readonly LineageService $lineage) {}

    /** @param  array  $data Validated input from UpdatePregnancyRecordRequest. */
    public function update(User $actor, PregnancyRecord $record, array $data): PregnancyRecord
    {
        Gate::forUser($actor)->authorize('update', $record);

        return DB::transaction(function () use ($actor, $record, $data) {
            // Use the same owner -> cattle -> record lock order for all F10 writes.
            $this->lineage->lockHerd($record->cattle->farmer_id);
            $cattle = Cattle::query()->whereKey($record->cattle_id)->lockForUpdate()->firstOrFail();
            $locked = $cattle->pregnancyRecords()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('cattle', $cattle);

            Gate::forUser($actor)->authorize('update', $locked);

            if ($locked->version !== (int) $data['version']) {
                throw new ConflictHttpException(__('This pregnancy record has changed. Reload it before saving again.'));
            }

            if (! $locked->isActive()) {
                throw ValidationException::withMessages(['status' => __('Closed pregnancy records cannot be updated.')]);
            }

            $status = $data['status'];
            if ($status === PregnancyRecord::STATUS_CALVED || ($status !== $locked->status && ! $locked->canTransitionTo($status))) {
                throw ValidationException::withMessages(['status' => __('This pregnancy status change is not allowed.')]);
            }

            $inseminationId = $data['insemination_record_id'] ?? null;
            if ($inseminationId !== null && InseminationRecord::query()
                ->whereKey($inseminationId)->where('cattle_id', $cattle->id)
                ->lockForUpdate()->first(['id']) === null) {
                throw ValidationException::withMessages(['insemination_record_id' => __('Select an insemination record belonging to this animal.')]);
            }

            $locked->forceFill([
                'checked_on' => $data['checked_on'],
                'status' => $status,
                'expected_calving_on' => $data['expected_calving_on'] ?? null,
                'next_check_on' => $data['next_check_on'] ?? null,
                'insemination_record_id' => $inseminationId,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($locked->isDirty()) {
                $locked->version++;
                $locked->save();
            }

            return $locked;
        });
    }
}
