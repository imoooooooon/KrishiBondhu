{{-- F26: "Paid online" or "Payment being checked", as text and icon. Nothing when no money was taken online. $order: Order with settledPayment. --}}
@if ($order->settledPayment?->status === \App\Models\Payment::STATUS_PAID)
    <x-ui.badge tone="success" icon="credit-card">{{ __('Paid online') }}</x-ui.badge>
@elseif ($order->settledPayment)
    <x-ui.badge tone="warning" icon="triangle-alert">{{ __('Payment being checked') }}</x-ui.badge>
@endif
