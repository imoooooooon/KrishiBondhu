<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\Booking;
use App\Services\WageGuidanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F21: the usual agreed wage for the same kind of work, only when no single person's wage can be read from it. */
class WageGuidanceTest extends TestCase
{
    use RefreshDatabase, WorkerBookingHelpers;

    public function test_it_shows_the_rounded_middle_half_of_comparable_bookings(): void
    {
        foreach (['300', '612', '650', '688', '2000'] as $amount) {
            $this->bookedFor($amount);
        }
        $this->bookedFor('5000', ['work_type' => 'weeding']);                                                  // other work
        $this->bookedFor('90', ['work_type' => 'harvesting'], $this->wage('90', 'unit', ['unit_label' => 'bag'])); // other basis

        $this->assertSame(['low' => 610, 'high' => 690, 'count' => 5], $this->guidance());

        $job = $this->job($this->farmer(), ['work_type' => 'harvesting']);
        $this->get(route('jobs.show', $job))->assertOk()->assertSee('Usual wage: Harvesting')->assertSee('610')->assertSee('690');
        $this->get(route('jobs.show', $this->job($this->farmer(), ['work_type' => 'planting'])))->assertOk()->assertDontSee('Usual wage');
    }

    public function test_cancelled_and_old_bookings_do_not_count(): void
    {
        $bookings = array_map(fn (string $amount) => $this->bookedFor($amount), ['600', '610', '620', '630', '640']);
        $this->assertNotNull($this->guidance());

        $bookings[0]->forceFill(['status' => Booking::STATUS_CANCELLED])->save();
        $this->assertNull($this->guidance());

        $bookings[0]->forceFill(['status' => Booking::STATUS_CONFIRMED, 'confirmed_at' => now()->subDays(91)])->save();
        $this->assertNull($this->guidance());
    }

    public function test_nothing_is_shown_when_the_wages_come_from_too_few_people(): void
    {
        $farmers = [$this->farmer(), $this->farmer()];
        foreach (range(0, 5) as $i) {
            $this->bookedFor('600', ['work_type' => 'harvesting'], null, $farmers[$i % 2]); // 6 workers, only 2 farmers
        }
        $this->assertNull($this->guidance());

        $this->bookedFor('600');
        $this->assertSame(7, $this->guidance()['count']);
    }

    public function test_task_wages_and_other_work_are_never_compared(): void
    {
        foreach (range(1, 5) as $i) {
            $this->bookedFor('600', ['work_type' => 'other']);
            $this->bookedFor('3000', ['work_type' => 'harvesting'], $this->wage('3000', 'task'));
        }

        $service = app(WageGuidanceService::class);
        $this->assertNull($service->for('other', 'daily', null));
        $this->assertNull($service->for('harvesting', 'task', null));
    }

    private function guidance(): ?array
    {
        return app(WageGuidanceService::class)->for('harvesting', 'daily', null);
    }

    private function bookedFor(string $amount, array $job = ['work_type' => 'harvesting'], ?array $wage = null, $farmer = null): Booking
    {
        $farmer ??= $this->farmer();

        return $this->booking($farmer, $this->worker(), $this->job($farmer, $job), $wage ?? $this->wage($amount));
    }
}
