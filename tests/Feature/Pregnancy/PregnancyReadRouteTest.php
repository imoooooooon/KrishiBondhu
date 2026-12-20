<?php

namespace Tests\Feature\Pregnancy;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PregnancyReadRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_owner_can_view_history_details_and_edit_a_confirmed_record(): void
    {
        $record = PregnancyRecord::factory()->confirmed(now(CattleAge::TIMEZONE)->addMonths(6)->toDateString())->create();
        $this->actingAs($record->cattle->farmer);

        $this->get(route('cattle.pregnancies.index', $record->cattle))->assertOk()->assertViewIs('pregnancies.index');
        $this->get(route('pregnancies.show', $record))->assertOk()->assertViewIs('pregnancies.show')
            ->assertSee(route('pregnancies.calving', $record));
        $this->get(route('pregnancies.edit', $record))->assertOk()->assertViewIs('pregnancies.edit')
            ->assertSee('name="version"', false)->assertViewHas('statusOptions', fn ($options) => ! isset($options[PregnancyRecord::STATUS_PENDING]));
    }

    public function test_other_farmers_cannot_view_history_details_or_edit_form(): void
    {
        $record = PregnancyRecord::factory()->create();
        $other = Cattle::factory()->create()->farmer;
        $this->actingAs($other);

        $this->get(route('cattle.pregnancies.index', $record->cattle))->assertNotFound();
        $this->get(route('pregnancies.show', $record))->assertNotFound();
        $this->get(route('pregnancies.edit', $record))->assertNotFound();
    }

    public function test_archived_and_closed_records_remain_readable_but_not_editable(): void
    {
        $cattle = Cattle::factory()->archived()->create();
        $record = PregnancyRecord::factory()->for($cattle)->create();
        $this->actingAs($cattle->farmer);
        $this->get(route('pregnancies.show', $record))->assertOk()->assertViewHas('canEdit', false);
        $this->get(route('pregnancies.edit', $record))->assertForbidden();

        $closed = PregnancyRecord::factory()->create(['status' => PregnancyRecord::STATUS_NOT_PREGNANT]);
        $this->actingAs($closed->cattle->farmer);
        $this->get(route('pregnancies.show', $closed))->assertOk()->assertViewHas('canEdit', false);
        $this->get(route('pregnancies.edit', $closed))->assertForbidden();
    }
}
