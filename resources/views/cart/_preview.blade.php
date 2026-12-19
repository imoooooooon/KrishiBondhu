{{-- The small cart window under the header icon (cart.show?preview=1). Newest items first, at most 4. $lines: own cart lines. --}}
@use('App\Models\CropListing')
<p class="t-body-strong">{{ __('Cart') }} · {{ trans_choice(':count item|:count items', $lines->count(), ['count' => CropListing::localiseDigits((string) $lines->count())]) }}</p>
@if ($lines->isEmpty())
    <p class="t-callout t-muted">{{ __('Your cart is empty') }}</p>
@else
    <ul class="cart-menu__list">
        @foreach ($lines->sortByDesc('id')->take(4) as $line)
            <li class="cart-menu__item">
                @include('cart._photo')
                <span class="cart-menu__text">
                    <span class="t-callout order-text">{{ $line->item()->offerTitle() }}</span>
                    <span class="t-caption t-muted">{{ $line->quantityForDisplay() }} {{ $line->unitLabel() }} · {{ $line->sellerName() }}</span>
                </span>
                <x-ui.price :amount="$line->lineSubtotal()" :decimals="2" class="t-callout" />
            </li>
        @endforeach
    </ul>
    @if ($lines->count() > 4)
        <p class="t-caption t-muted">{{ trans_choice('and :count more item|and :count more items', $lines->count() - 4, ['count' => CropListing::localiseDigits((string) ($lines->count() - 4))]) }}</p>
    @endif
    <x-ui.button size="md" icon="arrow-right" :href="route('cart.show')" block>{{ __('View cart') }}</x-ui.button>
@endif
