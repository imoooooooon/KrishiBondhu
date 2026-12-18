{{--
    The costs of one order (F4), used on the review page (checkout.show) and the order pages (orders.show).
    $goods: goods subtotal. $costs: null (goods only) or ['delivery', 'packaging', 'platform', 'total'] in taka.
    With $costs: $method (the delivery in words), $buyerDistrict, $sellerDistrict (either may be null), $weightKg.
    $percent: the platform rate, on the review page only. An order keeps its amounts, not the rate it was made with.
--}}
@use('App\Models\CropListing')
@use('App\Services\Districts')
<dl class="order-costs">
    <div><dt>{{ __('Goods subtotal') }}</dt><dd><x-ui.price :amount="$goods" :decimals="2" /></dd></div>
    @if ($costs)
        <div>
            <dt>{{ __('Delivery') }} <span class="t-caption t-muted">{{ $method }}@if ($buyerDistrict) · {{ $buyerDistrict === $sellerDistrict
                ? __('inside :district', ['district' => Districts::label($buyerDistrict)])
                : __('to :district, another district', ['district' => Districts::label($buyerDistrict)]) }}@endif</span></dt>
            <dd><x-ui.price :amount="$costs['delivery']" :decimals="2" /></dd>
        </div>
        <div><dt>{{ __('Packaging') }} <span class="t-caption t-muted">{{ __('about :weight kg', ['weight' => CropListing::localiseDigits(CropListing::trimDecimal($weightKg))]) }}</span></dt><dd><x-ui.price :amount="$costs['packaging']" :decimals="2" /></dd></div>
        <div><dt>{{ __('Platform charge') }}@if ($percent ?? null) <span class="t-caption t-muted">{{ __(':percent% of the goods', ['percent' => CropListing::localiseDigits($percent)]) }}</span>@endif</dt><dd><x-ui.price :amount="$costs['platform']" :decimals="2" /></dd></div>
        <div class="order-costs__total t-title-2"><dt>{{ __('Total') }}</dt><dd><x-ui.price :amount="$costs['total']" :decimals="2" /></dd></div>
    @endif
</dl>
