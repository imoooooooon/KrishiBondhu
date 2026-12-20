{{--
    Whether an order was paid online (F26), on the order page of both sides: the content of its "Payment" line.
    "Not paid online" never says "unpaid": the buyer may have paid the seller directly, which the website cannot know.
    $order (with settledPayment), $isBuyer, $arrangement, $canPayNow (the buyer's "Pay online" box is on this page).
--}}
@use('App\Models\Order')
@use('App\Models\Payment')
@use('App\Models\PriceOffer')
@php $payment = $order->settledPayment; @endphp
@if ($payment)
    <span class="cluster">
        @include('orders._payment-badge')
        @if ($payment->status === Payment::STATUS_PAID)
            <span class="order-text">{{ implode(' · ', array_filter([$payment->method, PriceOffer::timestampForDisplay($payment->paid_at)])) }}</span>
        @endif
    </span>
    @if ($payment->status === Payment::STATUS_REVIEW)
        <p class="t-callout">{{ $isBuyer ? __('A payment arrived but does not match this order. Do not pay again.') : __('A payment arrived but does not match this order. Do not count it as paid yet.') }}</p>
    @endif
    @if ($isBuyer)
        <a href="{{ route('payments.show', $payment) }}">{{ __('See the payment') }}</a>
    @endif
@elseif ($order->status === Order::STATUS_CANCELLED)
    {{ __('Nothing to pay: the order was cancelled.') }}
@elseif (! $arrangement)
    {{ __('Settle the payment and delivery with the other side.') }}
@elseif ($canPayNow)
    {{ __('Not paid online. Pay online below, or settle it with the other side.') }}
@else
    {{ __('Not paid online. Settle the payment with the other side.') }}
@endif
