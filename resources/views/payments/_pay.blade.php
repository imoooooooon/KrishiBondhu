{{--
    "Pay online" on the buyer's order page (F26). Included only for the order's buyer.
    $order, $paymentBlocker: null when the order can be paid now, otherwise a PaymentService::BLOCKED_* code.
    The form sends no amount: the server uses the order's saved total. Card details are typed on the provider's page.
--}}
@use('App\Services\PaymentService')
@if ($paymentBlocker === null)
    <section class="card order-actions stack stack-sm" aria-labelledby="pay-title">
        <h2 class="t-title-3" id="pay-title">{{ __('Pay online') }}</h2>
        <p>{{ __('Amount to pay:') }} <x-ui.price :amount="$order->deliveryArrangement->total" :decimals="2" /></p>
        <p class="t-callout">{{ __('Card, mobile banking (such as bKash) or internet banking. You choose on the secure page of SSLCommerz.') }}</p>
        <x-ui.alert tone="warning" :title="__('This is a test: no real money is taken')">{{ __('Do not enter the details of a real card or account.') }}</x-ui.alert>
        <form method="POST" action="{{ route('payments.store', $order) }}" data-submit-once>
            @csrf
            <x-ui.button type="submit" icon="credit-card">{{ __('Pay online') }}</x-ui.button>
        </form>
        <p class="t-caption t-muted">{{ __('Paying online is optional. You can still settle the payment directly.') }}</p>
    </section>
@elseif (in_array($paymentBlocker, [PaymentService::BLOCKED_NOT_STARTED, PaymentService::BLOCKED_AMOUNT], true))
    <section class="card stack stack-sm" aria-labelledby="pay-title">
        <h2 class="t-title-3" id="pay-title">{{ __('Pay online') }}</h2>
        <p class="t-callout">{{ PaymentService::message($paymentBlocker, $order) }}</p>
    </section>
@endif
