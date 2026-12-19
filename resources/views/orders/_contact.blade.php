{{--
    How the two sides of one order reach each other (F4, issue #108). Included only by orders.show, which only the
    order's buyer and seller can open. The other side's name and phone are hidden once the order is cancelled.
    $order, $isBuyer, $arrangement (null on orders placed before F4).
--}}
@use('App\Services\DeliveryCostService')
@use('App\Services\Districts')
@php
    $other = $order->sharesContact() ? ($isBuyer ? $order->seller : $order->buyer) : null;
    $address = $arrangement?->delivery_address;
    $collects = $arrangement && in_array($arrangement->method, DeliveryCostService::FREE_METHODS, true);
    $isCrop = $order->catalog === \App\Models\Order::CATALOG_CROP;
@endphp
@if ($other || ($isBuyer && $address))
    <section class="card stack" aria-labelledby="contact-title">
        <h2 class="t-title-3" id="contact-title">{{ $other ? ($isBuyer ? ($isCrop ? __('Contact the farmer') : __('Contact the seller')) : __('Contact the buyer')) : __('Delivery address') }}</h2>
        <dl class="order-facts">
            @if ($other)
                <div><dt>{{ __('Name') }}</dt><dd class="order-text">{{ $other->name }}</dd></div>
                <div><dt>{{ __('Mobile number') }}</dt><dd><a class="t-num t-body-strong" href="tel:{{ $other->phone }}">{{ $other->phone }}</a></dd></div>
            @endif
            @if ($address)
                <div><dt>{{ $isBuyer ? __('Your delivery address') : __('Delivery address') }}</dt>
                    <dd class="order-text">{{ $address }}@if ($arrangement->buyer_district), {{ Districts::label($arrangement->buyer_district) }}@endif</dd></div>
            @elseif ($other && $arrangement && ! $collects)
                <div><dt>{{ __('Delivery address') }}</dt><dd>{{ $isBuyer ? __('This order has no address. Tell them by phone where to deliver.') : __('This order has no address. Ask the buyer by phone.') }}</dd></div>
            @elseif ($other && $isBuyer && $collects)
                <div><dt>{{ __('Collect from') }}</dt><dd>@if ($arrangement->seller_district){{ Districts::label($arrangement->seller_district) }} · @endif{{ __('Ask by phone for the exact place and time.') }}</dd></div>
            @endif
        </dl>
        @if ($other)
            <p class="t-caption t-muted">{{ __('They see your name and mobile number too. Other buyers and sellers do not see your number.') }}</p>
        @endif
    </section>
@endif
