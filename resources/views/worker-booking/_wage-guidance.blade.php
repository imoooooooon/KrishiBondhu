{{--
    Usual agreed wage for the same kind of work (F21). $guidance: WageGuidanceService::for(), or null (nothing is shown).
    $job gives the work type and the words after the amount.
--}}
@if ($guidance)
    <x-ui.alert tone="info" :title="__('Usual wage: :type', ['type' => $job->workTypeLabel()])">
        <p>
            <x-ui.price :amount="$guidance['low']" />@if ($guidance['high'] > $guidance['low']) – <x-ui.price :amount="$guidance['high']" />@endif
            {{ $job->wageLabel() }}
        </p>
        <p class="t-callout">{{ __('From :count bookings confirmed in the last :days days. You can agree on another wage.', ['count' => $guidance['count'], 'days' => \App\Services\WageGuidanceService::DAYS]) }}</p>
    </x-ui.alert>
@endif
