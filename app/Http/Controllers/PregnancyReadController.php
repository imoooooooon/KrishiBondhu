<?php

namespace App\Http\Controllers;

use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** F10: private pregnancy history and forms; writes are handled by the write controller. */
class PregnancyReadController extends Controller
{
    public function index(Cattle $cattle): View
    {
        Gate::authorize('viewAny', [PregnancyRecord::class, $cattle]);

        return view('pregnancies.index', [
            'cattle' => $cattle,
            'records' => $cattle->pregnancyRecords()->orderByDesc('checked_on')->orderByDesc('id')->paginate(Cattle::HISTORY_PER_PAGE),
            'canCreate' => $cattle->sex === 'female' && Gate::allows('create', [PregnancyRecord::class, $cattle]),
            'statusLabels' => $this->statusLabels(),
        ]);
    }

    public function create(Cattle $cattle): View
    {
        Gate::authorize('create', [PregnancyRecord::class, $cattle]);
        abort_unless($cattle->sex === 'female', 403);

        return view('pregnancies.create', [
            'cattle' => $cattle,
            'today' => CattleAge::today(),
            'inseminationOptions' => $this->inseminationOptions($cattle),
            'statusOptions' => $this->editableStatuses(),
        ]);
    }

    public function show(PregnancyRecord $pregnancy): View
    {
        Gate::authorize('view', $pregnancy);
        $pregnancy->loadMissing('inseminationRecord');
        $canEdit = $pregnancy->isActive() && Gate::allows('update', $pregnancy);

        return view('pregnancies.show', [
            'record' => $pregnancy,
            'cattle' => $pregnancy->cattle,
            'today' => CattleAge::today(),
            'canEdit' => $canEdit,
            'canCalve' => $canEdit && $pregnancy->canTransitionTo(PregnancyRecord::STATUS_CALVED),
            'statusLabels' => $this->statusLabels(),
        ]);
    }

    public function edit(PregnancyRecord $pregnancy): View
    {
        Gate::authorize('update', $pregnancy);
        abort_unless($pregnancy->isActive(), 403);

        return view('pregnancies.edit', [
            'record' => $pregnancy,
            'cattle' => $pregnancy->cattle,
            'today' => CattleAge::today(),
            'inseminationOptions' => $this->inseminationOptions($pregnancy->cattle),
            'statusOptions' => $this->editableStatuses($pregnancy),
        ]);
    }

    private function inseminationOptions(Cattle $cattle): array
    {
        return ['' => __('Not linked')] + InseminationRecord::query()
            ->where('cattle_id', $cattle->id)
            ->orderByDesc('service_date')
            ->orderByDesc('id')
            ->get(['id', 'service_date', 'sire_reference'])
            ->mapWithKeys(fn (InseminationRecord $record) => [
                $record->id => $record->service_date->toDateString().' — '.$record->sire_reference,
            ])->all();
    }

    private function statusLabels(): array
    {
        return [
            PregnancyRecord::STATUS_PENDING => __('Pending'),
            PregnancyRecord::STATUS_CONFIRMED => __('Confirmed'),
            PregnancyRecord::STATUS_NOT_PREGNANT => __('Not pregnant'),
            PregnancyRecord::STATUS_CALVED => __('Calved'),
        ];
    }

    private function editableStatuses(?PregnancyRecord $record = null): array
    {
        $options = $this->statusLabels();
        unset($options[PregnancyRecord::STATUS_CALVED]);

        return array_filter($options, fn (string $status) => $record === null || $record->status === $status || $record->canTransitionTo($status), ARRAY_FILTER_USE_KEY);
    }
}
