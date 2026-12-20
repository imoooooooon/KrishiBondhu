<?php

namespace Tests\Feature\Pregnancy;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PregnancyRecordPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_owner_can_read_archived_history_but_cannot_create_or_update_records(): void
    {
        $cattle = Cattle::factory()->archived()->create();
        $record = PregnancyRecord::factory()->for($cattle, 'cattle')->create();
        $gate = Gate::forUser($cattle->farmer);

        $this->assertTrue($gate->allows('viewAny', [PregnancyRecord::class, $cattle]));
        $this->assertTrue($gate->allows('view', $record));
        $this->assertTrue($gate->denies('create', [PregnancyRecord::class, $cattle]));
        $this->assertTrue($gate->denies('update', $record));
    }

    public function test_owner_can_create_and_update_for_active_cattle(): void
    {
        $record = PregnancyRecord::factory()->create();
        $gate = Gate::forUser($record->cattle->farmer);

        $this->assertTrue($gate->allows('create', [PregnancyRecord::class, $record->cattle]));
        $this->assertTrue($gate->allows('update', $record));
    }

    public function test_other_farmer_cannot_discover_archived_records(): void
    {
        $cattle = Cattle::factory()->archived()->create();
        $record = PregnancyRecord::factory()->for($cattle, 'cattle')->create();
        $other = Cattle::factory()->create()->farmer;
        $gate = Gate::forUser($other);

        $this->assertSame(404, $gate->inspect('view', $record)->status());
        $this->assertSame(404, $gate->inspect('create', [PregnancyRecord::class, $cattle])->status());
        $this->assertSame(404, $gate->inspect('update', $record)->status());
    }
}
