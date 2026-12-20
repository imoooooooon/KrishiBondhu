{{--
    F14: the price trend chart, an SVG drawn on the server (no JavaScript, no package). Included by trends.blade.php.
    $chart: PriceTrendChart::build(). $title: what it shows. $unit: kg, litre or dozen.
    The same prices are in the table below it, which is what screen readers get: the drawing is one labelled image.
    The highest price has a gold dot and the lowest a blue one, both bigger and with the price written beside them, so
    the colour is never the only sign.
    Pointing at (or tapping) a day shows its date and price at the top: CSS only, see .trend-chart in markets.css.
--}}
@use('App\Models\CropListing')
@use('App\Services\PriceTrendChart')
@php $taka = fn ($price) => CropListing::localiseDigits('৳ '.number_format((float) $price->unit_price, 2)); @endphp
<figure class="card trend-chart">
    <div class="trend-chart__body">
        <svg class="trend-chart__scale" height="{{ PriceTrendChart::HEIGHT }}" aria-hidden="true">
            @foreach ($chart['ticks'] as $tick)
                <text x="100%" y="{{ $tick['y'] }}" dy="0.35em" text-anchor="end">{{ $tick['label'] }}</text>
            @endforeach
        </svg>
        <svg class="trend-chart__plot" width="100%" height="{{ PriceTrendChart::HEIGHT }}" role="img" aria-label="{{ $title }}. {{ __('The same prices are in the table below.') }}">
            @foreach ($chart['ticks'] as $tick)
                <line class="trend-chart__grid" x1="0" x2="100%" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" />
            @endforeach
            @foreach ($chart['dates'] as $date)
                <text x="{{ $date['x'] }}%" y="{{ PriceTrendChart::HEIGHT - 8 }}" text-anchor="{{ $date['anchor'] }}">{{ $date['label'] }}</text>
            @endforeach
            @foreach ($chart['lines'] as $line)
                <line class="trend-chart__line" x1="{{ $line['x1'] }}%" y1="{{ $line['y1'] }}" x2="{{ $line['x2'] }}%" y2="{{ $line['y2'] }}" />
            @endforeach
            @foreach ($chart['points'] as $point)
                <g class="trend-chart__day">
                    <rect class="trend-chart__hit" x="{{ $point['band_x'] }}%" y="0" width="{{ $point['band_width'] }}%" height="100%" />
                    <line class="trend-chart__guide" x1="{{ $point['x'] }}%" x2="{{ $point['x'] }}%" y1="28" y2="{{ PriceTrendChart::HEIGHT - 28 }}" />
                    <circle @class(['trend-chart__dot', 'trend-chart__dot--'.$point['mark'] => $point['mark'], 'trend-chart__dot--quiet' => ! $point['dot']]) cx="{{ $point['x'] }}%" cy="{{ $point['y'] }}" r="{{ $point['mark'] ? 7 : 4 }}" />
                    @if ($point['mark'])
                        <text class="trend-chart__mark" x="{{ $point['x'] }}%" y="{{ $point['y'] }}" dy="{{ $point['mark'] === 'highest' ? -15 : 24 }}" text-anchor="{{ $point['anchor'] }}">{{ $taka($point['price']) }}</text>
                    @endif
                    <text class="trend-chart__readout" x="50%" y="16" text-anchor="middle">{{ $point['price']->priceDateForDisplay() }}: {{ $taka($point['price']) }} /{{ $unit }}</text>
                </g>
            @endforeach
        </svg>
    </div>
    <figcaption class="t-caption t-muted">
        {{ __('Point at or tap a day to see its price.') }}
        @unless ($chart['from_zero']) {{ __('The price scale does not start at 0, so small changes look bigger.') }} @endunless
        @if ($chart['broken']) {{ CropListing::localiseDigits(__('The line breaks where more than :days days in a row have no price.', ['days' => PriceTrendChart::MAX_MISSING_DAYS])) }} @endif
    </figcaption>
</figure>
