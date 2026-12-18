{{--
    Review and confirm one order (route checkout.show, signed in). F5. Controller: CheckoutController@show.
    $review: built on the server from the cart group, F2 award or F3 agreement (CheckoutService), saved in the session
    under its token. $district: the district in the address, kept in the form even while the choice is incomplete. Reading order (spec §8): seller → source → lines (quantity × price per unit = line subtotal) →
    delivery terms (F2) → delivery choice (F4) → every cost and the total (F4) → cancellation terms → Confirm order.
    The delivery form (GET) opens this page again with the choice; the confirm form sends only the token.
    Problems (sold out, short, hidden, changed) are listed and there is no button.
--}}
@use('App\Models\AgriculturalProduct')
@use('App\Models\CropListing')
@use('App\Models\DeliveryArrangement')
@use('App\Models\Order')
@use('App\Services\DeliveryCostService')
@use('App\Services\Districts')
@php
    $isCrop = $review['catalog'] === Order::CATALOG_CROP;
    $unitLabel = fn (string $code) => $isCrop ? CropListing::unitShortLabel($code) : AgriculturalProduct::unitShortLabel($code);
    $quote = $review['quote'];
    $costs = $quote['costs'];
    $choices = DeliveryArrangement::choiceLabels();
    $mustChoose = count($quote['options']) > 1 || $quote['needs_district'] && ! $review['delivery'] || $costs === null;
    $changed = session('checkout_problems') ?? []; // why the last confirmation was refused (shown once)
    $problems = $review['problems'];               // why THIS review cannot be confirmed
    $backUrl = match ($review['source']) {
        Order::SOURCE_BULK_AWARD => route('bulk-requests.show', $review['source_id']),
        Order::SOURCE_PRICE_OFFER => route('negotiations.show', $review['source_id']),
        default => route('cart.show'),
    };
@endphp
<x-layouts.app :title="__('Review your order')" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/orders.css').'?v='.@filemtime(public_path('css/orders.css')) }}"></x-slot:head>

    <x-ui.page-header :title="__('Review your order')">
        <x-slot:breadcrumbs><a href="{{ $backUrl }}">{{ $review['source'] === Order::SOURCE_CART ? __('Cart') : __('Back to the agreement') }}</a></x-slot:breadcrumbs>
    </x-ui.page-header>

    @if ($changed !== [])
        <x-ui.alert tone="warning" role="alert" tabindex="-1" data-error-summary class="mb-6" :title="__('Your order was not placed. Please check the current terms below.')">
            <ul class="order-error-list">@foreach (array_unique($changed) as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        </x-ui.alert>
    @endif
    @if ($problems !== [])
        <x-ui.alert tone="warning" role="alert" tabindex="-1" data-error-summary class="mb-6" :title="__('This order cannot be placed as it is.')">
            <ul class="order-error-list">@foreach (array_unique($problems) as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        </x-ui.alert>
    @endif

    <section class="card order-review stack" aria-labelledby="review-title">
        <h2 class="t-title-2" id="review-title">
            {{ $isCrop ? __('Crops from a farmer') : __('Farm supplies from a seller') }}
        </h2>
        <p class="t-callout t-muted">{{ match ($review['source']) {
            Order::SOURCE_BULK_AWARD => __('From your selected bulk request offer: the agreed quantity and price, in full.'),
            Order::SOURCE_PRICE_OFFER => __('From your agreed bulk price: the agreed quantity and price, in full.'),
            default => __('From your cart, at today’s listed prices.'),
        } }}</p>

        <ul class="order-lines">
            @foreach ($review['lines'] as $line)
                @php $unit = $unitLabel($line['unit_code']); @endphp
                <li class="order-line order-line--review">
                    <span class="t-body-strong order-text">{{ $line['name'] }}</span>
                    <span class="t-num">{{ CropListing::localiseDigits(CropListing::trimDecimal($line['quantity'])) }} {{ $unit }} × <x-ui.price :amount="$line['unit_price']" :unit="$unit" /> =
                        <x-ui.price :amount="$line['line_subtotal']" :decimals="2" class="t-body-strong" /></span>
                </li>
            @endforeach
        </ul>

        @if ($review['delivery'])
            <dl class="order-facts">
                <div><dt>{{ __('Delivery') }}</dt><dd>{{ CropListing::deliveryLabels()[$review['delivery']['method']] ?? $review['delivery']['method'] }} · <span class="order-text">{{ $review['delivery']['area'] }}</span></dd></div>
                <div><dt>{{ __('Available from') }}</dt><dd>{{ CropListing::localiseDigits(\Illuminate\Support\Carbon::parse($review['delivery']['available_on'])->translatedFormat('j M Y')) }}</dd></div>
            </dl>
        @endif

        @if ($problems === [] && $mustChoose)
            <form method="GET" action="{{ route('checkout.show') }}#costs" class="order-delivery stack stack-sm">
                @foreach (request()->only(['seller', 'catalog', 'award', 'agreement']) as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ is_scalar($value) ? $value : '' }}">
                @endforeach
                @if (count($quote['options']) > 1)
                    <fieldset class="fieldset">
                        <legend class="field__label">{{ __('How will you get the goods?') }}</legend>
                        @foreach ($quote['options'] as $code)
                            <x-ui.checkbox type="radio" name="delivery" :value="$code" :checked="$quote['method'] === $code" required
                                :label="$choices[$code].(in_array($code, DeliveryCostService::FREE_METHODS, true) ? ' · '.__('no delivery charge') : '')" />
                        @endforeach
                    </fieldset>
                @endif
                @if (array_diff($quote['options'], DeliveryCostService::FREE_METHODS) !== [])
                    <x-ui.select name="district" :label="__('Your district')" :options="Districts::options()" :keywords="Districts::searchWords()"
                        :value="$quote['buyer_district'] ?? $district" :placeholder="__('Choose a district')"
                        :hint="__('Where the goods should go. Not needed if you collect them or arrange your own transport.')" />
                @endif
                <div><x-ui.button type="submit" :variant="$costs ? 'secondary' : 'primary'" icon="receipt">{{ $costs ? __('Update the cost') : __('Show the full cost') }}</x-ui.button></div>
            </form>
        @endif

        <div class="stack stack-sm" id="costs">
            @if ($quote['needs_district'] && $costs === null && $problems === [])
                <x-ui.alert tone="info">{{ __('Choose your district to see the delivery cost.') }}</x-ui.alert>
            @endif
            <dl class="order-costs">
                <div><dt>{{ __('Goods subtotal') }}</dt><dd><x-ui.price :amount="$review['goods_subtotal']" :decimals="2" /></dd></div>
                @if ($costs)
                    <div>
                        <dt>{{ __('Delivery') }} <span class="t-caption t-muted">{{ $choices[$quote['method']] }}@if ($quote['buyer_district']) · {{ $quote['buyer_district'] === $quote['seller_district']
                            ? __('inside :district', ['district' => Districts::label($quote['buyer_district'])])
                            : __('to :district, another district', ['district' => Districts::label($quote['buyer_district'])]) }}@endif</span></dt>
                        <dd><x-ui.price :amount="$costs['delivery']" :decimals="2" /></dd>
                    </div>
                    <div><dt>{{ __('Packaging') }} <span class="t-caption t-muted">{{ __('about :weight kg', ['weight' => CropListing::localiseDigits($quote['weight_kg'])]) }}</span></dt><dd><x-ui.price :amount="$costs['packaging']" :decimals="2" /></dd></div>
                    <div><dt>{{ __('Platform charge') }} <span class="t-caption t-muted">{{ __(':percent% of the goods', ['percent' => CropListing::localiseDigits(config('delivery.platform_percent'))]) }}</span></dt><dd><x-ui.price :amount="$costs['platform']" :decimals="2" /></dd></div>
                    <div class="order-costs__total t-title-2"><dt>{{ __('Total') }}</dt><dd><x-ui.price :amount="$costs['total']" :decimals="2" /></dd></div>
                @endif
            </dl>
            @if ($costs && $quote['buyer_district'] && $quote['seller_district'] === null)
                <p class="t-callout t-muted">{{ __('These items have no single seller district, so the rate for another district is used.') }}</p>
            @endif
        </div>
        <p class="t-callout">{{ $costs ? __('This is the full cost. Nothing is paid on the website yet.') : __('Delivery, packaging and platform charges are added when you choose the delivery.') }}</p>
        <p class="t-callout">{{ __('Confirming sets the stock aside for you. You can cancel the whole order until the seller starts processing it.') }}</p>

        @if ($problems === [] && $costs)
            <form method="POST" action="{{ route('checkout.store') }}" data-submit-once>
                @csrf
                <input type="hidden" name="review_token" value="{{ $review['token'] }}">
                <x-ui.button type="submit" icon="circle-check" block>{{ __('Confirm order') }}</x-ui.button>
            </form>
            <p class="t-caption t-muted">{{ __('This review is valid for :minutes minutes. If prices or stock change before you confirm, you will see the new terms first.', ['minutes' => CropListing::localiseDigits((string) \App\Services\CheckoutService::REVIEW_MINUTES)]) }}</p>
        @elseif ($problems !== [])
            <x-ui.button variant="secondary" icon="arrow-left" :href="$backUrl">{{ $review['source'] === Order::SOURCE_CART ? __('Back to the cart') : __('Back to the agreement') }}</x-ui.button>
        @endif
    </section>

    <x-slot:scripts><script src="{{ asset('js/negotiations.js').'?v='.@filemtime(public_path('js/negotiations.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
