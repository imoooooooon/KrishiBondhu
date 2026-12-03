{{-- F5: an order's state as text and icon, never colour alone. $order: Order. --}}
@switch($order->status)
    @case(\App\Models\Order::STATUS_PROCESSING)
        <x-ui.badge tone="info" icon="package">{{ __('Processing') }}</x-ui.badge>
        @break
    @case(\App\Models\Order::STATUS_COMPLETED)
        <x-ui.badge tone="success" icon="circle-check">{{ __('Completed') }}</x-ui.badge>
        @break
    @case(\App\Models\Order::STATUS_CANCELLED)
        <x-ui.badge icon="x">{{ __('Cancelled') }}</x-ui.badge>
        @break
    @default
        <x-ui.badge tone="warning" icon="clock">{{ __('Placed') }}</x-ui.badge>
@endswitch
