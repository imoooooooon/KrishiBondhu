{{--
    The result of one online payment (F26, payments.show), for the order's buyer only.
    $payment, $order, $paymentBlocker (see payments/_pay). "Check again" asks SSLCommerz; nothing here is taken from the
    address or the browser.
--}}
@use('App\Models\Payment')
@use('App\Models\PriceOffer')
@php
    [$tone, $title, $text] = match ($payment->status) {
        Payment::STATUS_PAID => ['success', __('Payment successful'), __('SSLCommerz confirmed this payment.')],
        Payment::STATUS_FAILED => ['danger', __('Payment failed'), __('The order is not paid. You can try again or settle the payment directly.')],
        Payment::STATUS_CANCELLED => ['neutral', __('Payment cancelled'), __('The order is not paid. You can try again or settle the payment directly.')],
        Payment::STATUS_REVIEW => ['warning', __('This payment must be checked'), __('SSLCommerz received a payment, but it does not match what we expected. Do not pay again. Keep the reference below.')],
        default => ['info', __('No result yet'), __('If you have paid, press “Check again”. Do not pay a second time before that.')],
    };
@endphp
<x-layouts.app :title="$title" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/orders.css').'?v='.@filemtime(public_path('css/orders.css')) }}"></x-slot:head>

    <x-ui.page-header :title="__('Online payment')" :subtitle="$order->reference()">
        <x-slot:breadcrumbs><a href="{{ route('orders.show', $order) }}">{{ $order->reference() }}</a></x-slot:breadcrumbs>
    </x-ui.page-header>

    @if ($errors->any())
        <x-ui.alert tone="danger" role="alert" tabindex="-1" data-error-summary class="mb-6">{{ $errors->first() }}</x-ui.alert>
    @elseif (session('status'))
        <x-ui.alert tone="info" role="status" class="mb-6">{{ session('status') }}</x-ui.alert>
    @endif

    <div class="stack stack-lg">
        <section class="card stack" aria-label="{{ __('Online payment') }}">
            <x-ui.alert :tone="$tone" role="status" :title="$title">{{ $text }}</x-ui.alert>
            <dl class="order-facts">
                <div><dt>{{ __('Amount') }}</dt><dd><x-ui.price :amount="$payment->amount" :decimals="2" /></dd></div>
                @if ($payment->method)
                    <div><dt>{{ __('Paid with') }}</dt><dd class="order-text">{{ $payment->method }}</dd></div>
                @endif
                <div><dt>{{ $payment->paid_at ? __('Paid') : __('Started') }}</dt><dd>{{ PriceOffer::timestampForDisplay($payment->paid_at ?? $payment->created_at) }}</dd></div>
                <div><dt>{{ __('Reference') }}</dt><dd class="order-text t-num">{{ $payment->reference }}</dd></div>
            </dl>
            <p class="t-caption t-muted">{{ __('This is a test: no real money is taken') }}</p>
            <div class="cluster">
                @if (! $payment->isSettled())
                    <form method="POST" action="{{ route('payments.check', $payment) }}" data-submit-once>
                        @csrf
                        <x-ui.button type="submit" :variant="$payment->status === Payment::STATUS_STARTED ? 'primary' : 'secondary'">{{ __('Check again') }}</x-ui.button>
                    </form>
                @endif
                <x-ui.button :variant="$payment->isSettled() ? 'primary' : 'tertiary'" icon="arrow-right" :href="route('orders.show', $order)">{{ __('Open the order') }}</x-ui.button>
            </div>
        </section>

        @if (in_array($payment->status, [Payment::STATUS_FAILED, Payment::STATUS_CANCELLED], true))
            @include('payments._pay')
        @endif
    </div>

    <x-slot:scripts><script src="{{ asset('js/negotiations.js').'?v='.@filemtime(public_path('js/negotiations.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
