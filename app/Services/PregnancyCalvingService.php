<?php

namespace App\Services;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** F10: close a confirmed pregnancy without overwriting another farmer request. */
class PregnancyCalvingService
{
    public function __construct(private readonly LineageService $lineage) {}

    /** @param  array  $data Validated input from RecordCalvingRequest. */
    public function record(User $actor, PregnancyRecord $record, array $data): PregnancyRecord
    {
        Gate::forUser($actor)->authorize('update', $record);

        return DB::transaction(function () use ($actor, $record, $data) {
            $this->lineage->lockHerd($record->cattle->farmer_id);
            $cattle = Cattle::query()->whereKey($record->cattle_id)->lockForUpdate()->firstOrFail();
            $locked = $cattle->pregnancyRecords()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('cattle', $cattle);

            Gate::forUser($actor)->authorize('update', $locked);

            if ($locked->version !== (int) $data['version']) {
                throw new ConflictHttpException(__('This pregnancy record has changed. Reload it before saving again.'));
            }

            if (! $locked->canTransitionTo(PregnancyRecord::STATUS_CALVED)) {
                throw ValidationException::withMessages(['actual_calving_on' => __('Only a confirmed pregnancy can be recorded as calved.')]);
            }

            // The check date might have changed since the request was validated.
            $dates = Validator::make($data, [
                'actual_calving_on' => [
                    'required',
                    'date_format:Y-m-d',
                    'before_or_equal:'.CattleAge::today(),
                    'after_or_equal:'.$locked->checked_on->toDateString(),
                ],
            ])->validate();

            $locked->status = PregnancyRecord::STATUS_CALVED;
            $locked->actual_calving_on = $dates['actual_calving_on'];
            $locked->version++;
            $locked->save();

            $locked->reminders()
                ->where('user_id', $cattle->farmer_id)
                ->whereIn('source_event', ['pregnancy_checkup', 'pregnancy_calving'])
                ->whereNull('completed_at')
                ->delete();

            return $locked;
        });
    }
}
