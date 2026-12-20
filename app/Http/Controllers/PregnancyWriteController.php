<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecordCalvingRequest;
use App\Http\Requests\StorePregnancyRecordRequest;
use App\Http\Requests\UpdatePregnancyRecordRequest;
use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Services\PregnancyCalvingService;
use App\Services\PregnancyRegistrationService;
use App\Services\PregnancyUpdateService;
use Illuminate\Http\RedirectResponse;

/** F10: connect validated HTTP writes to the existing transactional services. */
class PregnancyWriteController extends Controller
{
    public function store(StorePregnancyRecordRequest $request, Cattle $cattle, PregnancyRegistrationService $service): RedirectResponse
    {
        $record = $service->register($request->user(), $cattle, $request->validated());

        return redirect()->route('pregnancies.show', $record)->with('status', __('Pregnancy record saved.'));
    }

    public function update(UpdatePregnancyRecordRequest $request, PregnancyRecord $pregnancy, PregnancyUpdateService $service): RedirectResponse
    {
        $record = $service->update($request->user(), $pregnancy, $request->validated());

        return redirect()->route('pregnancies.show', $record)->with('status', __('Pregnancy record updated.'));
    }

    public function calving(RecordCalvingRequest $request, PregnancyRecord $pregnancy, PregnancyCalvingService $service): RedirectResponse
    {
        $record = $service->record($request->user(), $pregnancy, $request->validated());

        return redirect()->route('pregnancies.show', $record)->with('status', __('Calving recorded.'));
    }
}
