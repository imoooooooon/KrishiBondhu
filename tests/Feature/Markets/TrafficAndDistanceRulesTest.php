<?php

namespace Tests\Feature\Markets;

use App\Services\MarketDistanceService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * F12 business rules without the pages: the traffic multiplier for a departure time (Dhaka time), the
 * straight-line distance used when OSRM is unavailable, and how distances and times are written.
 */
class TrafficAndDistanceRulesTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> Dhaka time => period. 2026-12-05 is a Saturday. */
    public static function departures(): array
    {
        return [
            'Saturday 05:59, still night' => ['2026-12-05 05:59', 'night'],
            'Saturday 06:00, day starts' => ['2026-12-05 06:00', 'day'],
            'Saturday 07:29, before the rush' => ['2026-12-05 07:29', 'day'],
            'Saturday 07:30, morning rush starts' => ['2026-12-05 07:30', 'rush'],
            'Saturday 10:29, still rush' => ['2026-12-05 10:29', 'rush'],
            'Saturday 10:30, rush ends' => ['2026-12-05 10:30', 'day'],
            'Saturday 16:30, evening rush starts' => ['2026-12-05 16:30', 'rush'],
            'Saturday 20:29, still rush' => ['2026-12-05 20:29', 'rush'],
            'Saturday 20:30, rush ends' => ['2026-12-05 20:30', 'day'],
            'Saturday 21:59, still day' => ['2026-12-05 21:59', 'day'],
            'Saturday 22:00, night starts' => ['2026-12-05 22:00', 'night'],
            'Thursday 18:00, rush' => ['2026-12-10 18:00', 'rush'],
            'Friday 09:00, weekend: no rush hour' => ['2026-12-11 09:00', 'friday'],
            'Friday 23:00, night' => ['2026-12-11 23:00', 'night'],
        ];
    }

    #[DataProvider('departures')]
    public function test_the_traffic_period_follows_the_departure_time_in_dhaka(string $dhakaTime, string $period): void
    {
        $this->assertSame($period, MarketDistanceService::trafficPeriod(CarbonImmutable::parse($dhakaTime, 'Asia/Dhaka')));
    }

    public function test_a_time_in_another_timezone_is_converted_to_dhaka_time_first(): void
    {
        // 03:00 UTC is 09:00 in Dhaka: rush hour, not night.
        $this->assertSame('rush', MarketDistanceService::trafficPeriod(CarbonImmutable::parse('2026-12-05 03:00', 'UTC')));
    }

    public function test_the_multipliers_are_the_agreed_ones(): void
    {
        $this->assertSame(['rush' => 2.0, 'day' => 1.5, 'friday' => 1.2, 'night' => 1.1], MarketDistanceService::TRAFFIC);
    }

    public function test_straight_line_distance_uses_the_haversine_formula(): void
    {
        $this->assertSame(0.0, MarketDistanceService::straightKm(23.81, 90.41, 23.81, 90.41));
        // One degree of latitude is about 111.2 km anywhere on Earth.
        $this->assertEqualsWithDelta(111.2, MarketDistanceService::straightKm(23.0, 90.0, 24.0, 90.0), 0.1);
        // The same distance both ways.
        $this->assertEqualsWithDelta(
            MarketDistanceService::straightKm(23.81, 90.41, 22.34, 91.84),
            MarketDistanceService::straightKm(22.34, 91.84, 23.81, 90.41),
            0.000001,
        );
    }

    public function test_minutes_and_kilometres_are_written_for_people(): void
    {
        $this->assertSame('45 min', MarketDistanceService::formatMinutes(45));
        $this->assertSame('1 h', MarketDistanceService::formatMinutes(60));
        $this->assertSame('6 h 26 min', MarketDistanceService::formatMinutes(386));
        $this->assertSame('8.9 km', MarketDistanceService::formatKm(8.94));

        app()->setLocale('bn');
        $this->assertSame('১ ঘণ্টা ১০ মিনিট', MarketDistanceService::formatMinutes(70));
        $this->assertSame('২৫৭.৪ কিমি', MarketDistanceService::formatKm(257.4));
    }
}
