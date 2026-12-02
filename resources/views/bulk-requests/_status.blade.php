{{-- F2: a request's state as text and icon, never colour alone. $bulkRequest: BulkRequest. --}}
@switch($bulkRequest->effectiveStatus())
    @case(\App\Models\BulkRequest::STATUS_AWARDED)
        <x-ui.badge tone="success" icon="circle-check">{{ __('Offer selected') }}</x-ui.badge>
        @break
    @case(\App\Models\BulkRequest::STATUS_CLOSED)
        <x-ui.badge icon="x">{{ __('Closed without selection') }}</x-ui.badge>
        @break
    @case(\App\Models\BulkRequest::STATUS_EXPIRED)
        <x-ui.badge tone="warning" icon="clock">{{ __('Expired') }}</x-ui.badge>
        @break
    @default
        <x-ui.badge tone="info" icon="clock">{{ __('Open for offers') }}</x-ui.badge>
@endswitch
