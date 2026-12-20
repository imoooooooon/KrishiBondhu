<p>{{ __('f7.service_date') }}: {{ $values['service_date'] }}</p>
<p>{{ __('f7.sire') }}: {{ $values['sire_reference'] }}</p>
<p>{{ __('f7.cost') }}: ৳{{ $values['cost'] }}</p>
<p>{{ __('f7.agent') }}: {{ $values['agent_name'] }}</p>
@if (! empty($values['notes']))<p>{{ $values['notes'] }}</p>@endif
@php($check = $values['breeding_check'] ?? null)
@if (is_array($check))
    <div class="stack stack-sm">
        <h4 class="t-body-strong">{{ __('f7.saved_check') }}</h4>
        @if (! empty($check['direct_related']) || ! empty($check['shared_ancestor_count']))
            <p>{{ __('Recorded relationship found') }}</p>
        @endif
        @if (! empty($check['cow_incomplete']) || ! empty($check['sire_incomplete']))
            <p>{{ __('Family records are incomplete') }}</p>
        @endif
        @if (! empty($check['acknowledged_at']))<p>{{ __('f7.warning_reviewed') }}</p>@endif
        <p class="t-caption t-muted">{{ __('f7.historical_check') }}</p>
    </div>
@endif
