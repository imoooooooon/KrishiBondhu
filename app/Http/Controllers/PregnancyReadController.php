<?php

namespace App\Http\Controllers;

use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** F10: example read action; complete remaining read actions before routing. */
class PregnancyReadController extends Controller
{
    public function create(Cattle $cattle): View
    {
        Gate::authorize('create', [PregnancyRecord::class, $cattle]);
        abort_unless($cattle->sex === 'female', 403);

        return view('pregnancies.create', [
            'cattle' => $cattle,
            'today' => CattleAge::today(),
            'inseminationOptions' => ['' => __('Not linked')] + InseminationRecord::query()
                ->where('cattle_id', $cattle->id)
                ->orderByDesc('service_date')
                ->orderByDesc('id')
                ->get(['id', 'service_date', 'sire_reference'])
                ->mapWithKeys(fn (InseminationRecord $record) => [
                    $record->id => $record->service_date->toDateString().' — '.$record->sire_reference,
                ])->all(),
        ]);
    }

    // TODO(student): implement edit using the update policy and isActive().
    // TODO(student): implement index and show in the history milestone.
}
