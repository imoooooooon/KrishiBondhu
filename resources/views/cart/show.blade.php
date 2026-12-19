{{--
    The cart (route cart.show, signed in). F5. Controller: CartController@show.
    Lines are grouped under their seller's name. The ticked lines of one group are ordered together ("Select all" ticks a
    whole group, js/cart.js); the others stay in the cart. Each line: tick box, item, price per unit, the quantity form
    ("Update quantity", a normal form), Remove, and the line subtotal at today's price. The cart holds NO stock:
    a line that is sold out, short or hidden says so where it is, and the rest of the cart keeps working.
    Every form sends the cart version this page was opened with. Works without JavaScript.
--}}
@use('App\Models\CropListing')
@use('App\Models\Order')
@use('App\Models\PriceOffer')
<x-layouts.app :title="__('Cart')">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/orders.css').'?v='.@filemtime(public_path('css/orders.css')) }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Cart')" :subtitle="__('Nothing is reserved in the cart. Stock is set aside only when you confirm an order. Each seller’s items become a separate order.')">
            <x-slot:actions>
                <x-ui.button size="md" variant="secondary" icon="receipt" :href="route('orders.index')">{{ __('My purchases') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        @if (session('status'))
            <x-ui.alert tone="success" role="status" class="mb-6">{{ session('status') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert tone="danger" role="alert" tabindex="-1" data-error-summary class="mb-6" :title="__('This was not changed.')">
                <ul class="order-error-list">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
            </x-ui.alert>
        @endif
        @if (session('checkout_problems'))
            <x-ui.alert tone="warning" role="alert" class="mb-6" :title="__('Your order was not placed.')">
                <ul class="order-error-list">@foreach (session('checkout_problems') as $problem)<li>{{ $problem }}</li>@endforeach</ul>
            </x-ui.alert>
        @endif

        @if ($groups->isEmpty())
            <x-ui.empty-state icon="shopping-cart" :title="__('Your cart is empty')" :description="__('Add crops or farm supplies from their pages. You can buy from several sellers; each seller’s items become their own order.')">
                <div class="cluster">
                    <x-ui.button size="md" icon="wheat" :href="route('marketplace.index')">{{ __('Browse crops') }}</x-ui.button>
                    <x-ui.button size="md" variant="secondary" icon="store" :href="route('shop.index')">{{ __('Browse farm supplies') }}</x-ui.button>
                </div>
            </x-ui.empty-state>
        @endif

        @foreach ($groups as $key => $lines)
            @php
                $first = $lines->first();
                $isCrop = $first->catalog() === Order::CATALOG_CROP;
                $groupTotal = $lines->filter(fn ($l) => $l->isAvailable())->reduce(fn ($sum, $l) => $sum->plus($l->lineSubtotal()), \Brick\Math\BigDecimal::of('0'));
                $available = $lines->filter(fn ($l) => $l->isAvailable());
            @endphp
            <section class="card order-group" aria-labelledby="group-{{ $key }}" data-cart-group>
                <div class="order-group__head">
                    <div>
                        <h2 class="t-title-2 order-text" id="group-{{ $key }}">{{ $first->sellerName() }}</h2>
                        <p class="t-callout t-muted">{{ $isCrop ? __('Farmer · ticked crops are ordered together') : __('Seller · ticked farm supplies are ordered together') }}</p>
                    </div>
                    @if ($available->count() > 1)
                        {{-- Needs JavaScript, so cart.js shows it. The boxes themselves work without it. --}}
                        <label class="check" data-select-all hidden><input type="checkbox" checked><span>{{ __('Select all (:count)', ['count' => CropListing::localiseDigits((string) $available->count())]) }}</span></label>
                    @endif
                </div>
                <ul class="order-lines">
                    @foreach ($lines as $line)
                        @php $item = $line->item(); $unit = $line->unitLabel(); @endphp
                        <li class="order-line">
                            <label class="check order-line__tick">
                                <input type="checkbox" name="items[]" value="{{ $line->id }}" form="review-{{ $key }}" @checked($line->isAvailable()) @disabled(! $line->isAvailable())
                                    data-cart-item data-subtotal="{{ $line->lineSubtotal() }}" aria-label="{{ __('Order :item', ['item' => $item->offerTitle()]) }}">
                            </label>
                            <div class="order-line__item">
                                @include('cart._photo')
                                <div>
                                @if ($item->isOpenForOffers())
                                    <a href="{{ $item->publicUrl() }}" class="t-body-strong order-text">{{ $item->offerTitle() }}</a>
                                @else
                                    <span class="t-body-strong order-text">{{ $item->offerTitle() }}</span>
                                @endif
                                <span class="t-callout t-muted"><x-ui.price :amount="$item->offerListedPrice()" :unit="$unit" /> · {{ __(':quantity :unit available', ['quantity' => CropListing::localiseDigits(CropListing::trimDecimal($item->offerStock())), 'unit' => $unit]) }} · <span class="order-text">{{ $item->public_area ?? __('Not given yet') }}</span></span>
                                @unless ($line->isAvailable())
                                    <span class="order-line__warning t-callout"><x-ui.icon name="triangle-alert" size="16" />
                                        {{ ! $item->isOpenForOffers() ? __('No longer available.') : (\Brick\Math\BigDecimal::of($item->offerStock())->isZero() ? __('Sold out.') : __('Only :quantity :unit available now. Lower the quantity.', ['quantity' => CropListing::localiseDigits(CropListing::trimDecimal($item->offerStock())), 'unit' => $unit])) }}
                                    </span>
                                @endunless
                                </div>
                            </div>
                            <form method="POST" action="{{ route('cart.items.update', $line) }}" class="order-line__quantity" novalidate>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="cart_version" value="{{ $cart->version }}">
                                <input type="hidden" name="cart_line" value="{{ $line->id }}">
                                {{-- Every line's box is named "quantity": only the line that was sent shows its error and typed value. --}}
                                @php
                                    $thisLine = (string) old('cart_line') === (string) $line->id;
                                    $lineError = $thisLine ? $errors->first('quantity') : null;
                                @endphp
                                <div class="field">
                                    <label class="field__label" for="quantity-{{ $line->id }}">{{ __('Quantity (:unit)', ['unit' => $unit]) }}</label>
                                    <input id="quantity-{{ $line->id }}" name="quantity" type="text" class="input" inputmode="decimal" autocomplete="off"
                                        value="{{ $thisLine ? old('quantity') : CropListing::trimDecimal((string) $line->quantity) }}"
                                        @if ($lineError) aria-invalid="true" aria-describedby="quantity-{{ $line->id }}-error" @endif>
                                    @if ($lineError)<p class="field__error" id="quantity-{{ $line->id }}-error"><x-ui.icon name="circle-alert" size="16" />{{ $lineError }}</p>@endif
                                </div>
                                <x-ui.button type="submit" size="md" variant="secondary">{{ __('Update quantity') }}</x-ui.button>
                            </form>
                            <div class="order-line__total">
                                <span class="t-caption t-muted">{{ __('Line subtotal') }}</span>
                                <x-ui.price :amount="$line->lineSubtotal()" :decimals="2" class="t-body-strong" />
                                <form method="POST" action="{{ route('cart.items.destroy', $line) }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="cart_version" value="{{ $cart->version }}">
                                    <x-ui.button type="submit" size="md" variant="tertiary" icon="x">{{ __('Remove') }}</x-ui.button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="order-group__footer">
                    <p class="t-title-3" role="status">{{ __('Goods subtotal') }}: <x-ui.price :amount="(string) $groupTotal->toScale(2)" :decimals="2" data-cart-total /></p>
                    @if ($available->isNotEmpty())
                        <form method="GET" action="{{ route('checkout.show') }}" id="review-{{ $key }}">
                            <input type="hidden" name="seller" value="{{ $first->item()->offerOwnerId() }}">
                            <input type="hidden" name="catalog" value="{{ $first->catalog() }}">
                            <input type="hidden" name="items[]" value="0">{{-- so "nothing ticked" is not read as "everything" --}}
                            <x-ui.button type="submit" icon="arrow-right">{{ __('Review this order') }}</x-ui.button>
                        </form>
                    @else
                        <p class="t-callout">{{ __('Fix the marked items to review this order.') }}</p>
                    @endif
                </div>
            </section>
        @endforeach

        @if ($agreements->isNotEmpty() || $awards->isNotEmpty())
            <section class="order-section" aria-labelledby="deals-title">
                <h2 class="t-title-2" id="deals-title">{{ __('Agreed bulk deals waiting for an order') }}</h2>
                <p class="t-callout t-muted">{{ __('These are ordered separately and in full, at the price you agreed.') }}</p>
                <div class="list-group">
                    @foreach ($agreements as $deal)
                        <x-ui.list-row icon="hand-coins" :href="route('checkout.show', ['agreement' => $deal->id])"
                            :title="$deal->item_name.' · '.$deal->quantityForDisplay().' '.$deal->unitLabel()"
                            :subtitle="$deal->reference().' · '.__('৳:price per :unit', ['price' => PriceOffer::takaForDisplay((string) $deal->agreed_unit_price), 'unit' => $deal->unitLabel()])">
                            <span class="t-callout">{{ __('Review order') }}</span>
                        </x-ui.list-row>
                    @endforeach
                    @foreach ($awards as $award)
                        <x-ui.list-row icon="package" :href="route('checkout.show', ['award' => $award->bulk_request_id])"
                            :title="$award->crop_name.' · '.$award->quantityForDisplay().' '.$award->unitLabel()"
                            :subtitle="__('Request #:id', ['id' => CropListing::localiseDigits((string) $award->bulk_request_id)]).' · '.__('৳:price per :unit', ['price' => PriceOffer::takaForDisplay((string) $award->agreed_unit_price), 'unit' => $award->unitLabel()])">
                            <span class="t-callout">{{ __('Review order') }}</span>
                        </x-ui.list-row>
                    @endforeach
                </div>
            </section>
        @endif
    </div>

    <x-slot:scripts><script src="{{ asset('js/negotiations.js').'?v='.@filemtime(public_path('js/negotiations.js')) }}" defer></script>
        <script src="{{ asset('js/cart.js').'?v='.@filemtime(public_path('js/cart.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
