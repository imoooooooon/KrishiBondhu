{{--
    F12: one market's distance and journey time, on the right of a row in markets.index.
    $row comes from MarketDistanceService (by_road, km, traffic_minutes). A straight-line distance says so.
--}}
@use('App\Services\MarketDistanceService', 'Distance')
<span class="markets-distance">
    <span class="t-body-strong">{{ Distance::formatKm($row['km']) }}</span>
    @if ($row['by_road'])
        <span class="t-caption">{{ __('about :time', ['time' => Distance::formatMinutes($row['traffic_minutes'])]) }}</span>
    @else
        <span class="t-caption">{{ __('straight line') }}</span>
    @endif
</span>
