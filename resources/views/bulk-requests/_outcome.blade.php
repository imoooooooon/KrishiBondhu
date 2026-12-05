{{-- F2: what happened to a farmer's own offer. $bid: Bid with bulkRequest and bulkRequest.award loaded. --}}
@switch($bid->outcome())
    @case(\App\Models\Bid::OUTCOME_SELECTED)
        <x-ui.badge tone="success" icon="circle-check">{{ __('Selected') }}</x-ui.badge>
        @break
    @case(\App\Models\Bid::OUTCOME_NOT_SELECTED)
        <x-ui.badge icon="x">{{ __('Another offer selected') }}</x-ui.badge>
        @break
    @case(\App\Models\Bid::OUTCOME_CLOSED)
        <x-ui.badge icon="x">{{ __('Closed without selection') }}</x-ui.badge>
        @break
    @case(\App\Models\Bid::OUTCOME_EXPIRED)
        <x-ui.badge tone="warning" icon="clock">{{ __('Expired') }}</x-ui.badge>
        @break
    @default
        <x-ui.badge tone="info" icon="clock">{{ __('Waiting for the buyer') }}</x-ui.badge>
@endswitch
