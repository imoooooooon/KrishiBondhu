<?php

namespace Tests\Feature\Pregnancy;

use App\Http\Requests\StorePregnancyRecordRequest;
use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorePregnancyRecordRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        // Exercise the real FormRequest before the production controller is wired up.
        Route::post('/_test/pregnancy/{cattle}', function (StorePregnancyRecordRequest $request, Cattle $cattle) {
            return response()->json($request->validated());
        })->middleware(['auth', SubstituteBindings::class]);
    }

    public function test_pending_check_accepts_missing_optional_dates_and_insemination_link(): void
    {
        $cattle = Cattle::factory()->create();

        $this->actingAs($cattle->farmer)->postJson($this->url($cattle), $this->input())
            ->assertOk()->assertJsonPath('status', PregnancyRecord::STATUS_PENDING);
    }

    public function test_future_check_date_is_rejected(): void
    {
        $cattle = Cattle::factory()->create();

        $this->actingAs($cattle->farmer)->postJson($this->url($cattle), $this->input([
            'checked_on' => Carbon::parse(CattleAge::today())->addDay()->toDateString(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('checked_on');
    }

    public function test_confirmed_pregnancy_requires_a_calving_date_after_the_check(): void
    {
        $cattle = Cattle::factory()->create();
        $this->actingAs($cattle->farmer);
        $confirmed = ['status' => PregnancyRecord::STATUS_CONFIRMED];

        $this->postJson($this->url($cattle), $this->input($confirmed))
            ->assertUnprocessable()->assertJsonValidationErrors('expected_calving_on');

        $this->postJson($this->url($cattle), $this->input($confirmed + [
            'expected_calving_on' => CattleAge::today(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('expected_calving_on');

        $expected = Carbon::parse(CattleAge::today())->addMonths(4)->toDateString();
        $this->postJson($this->url($cattle), $this->input($confirmed + [
            'expected_calving_on' => $expected,
        ]))->assertOk()->assertJsonPath('expected_calving_on', $expected);
    }

    public function test_non_female_cattle_are_rejected(): void
    {
        foreach (['male', 'unknown'] as $sex) {
            $cattle = Cattle::factory()->create(['sex' => $sex]);

            $this->actingAs($cattle->farmer)->postJson($this->url($cattle), $this->input())
                ->assertUnprocessable()->assertJsonValidationErrors('cattle_id');
        }
    }

    public function test_an_existing_active_record_blocks_another_active_registration(): void
    {
        $record = PregnancyRecord::factory()->create();
        $cattle = $record->cattle;

        $this->actingAs($cattle->farmer)->postJson($this->url($cattle), $this->input())
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_registration_rejects_an_unknown_insemination_id_and_an_actual_calving_date(): void
    {
        $cattle = Cattle::factory()->create();

        $this->actingAs($cattle->farmer)->postJson($this->url($cattle), $this->input([
            'insemination_record_id' => 999999999,
            'actual_calving_on' => CattleAge::today(),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['insemination_record_id', 'actual_calving_on']);
    }

    public function test_archived_and_other_farmers_cattle_cannot_be_registered(): void
    {
        $cattle = Cattle::factory()->archived()->create();
        $other = Cattle::factory()->create()->farmer;

        $this->actingAs($cattle->farmer)->postJson($this->url($cattle), $this->input())
            ->assertForbidden();

        $this->actingAs($other)->postJson($this->url($cattle), $this->input())
            ->assertNotFound();
    }

    private function url(Cattle $cattle): string
    {
        return '/_test/pregnancy/'.$cattle->id;
    }

    private function input(array $overrides = []): array
    {
        return array_replace([
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_PENDING,
        ], $overrides);
    }
}
