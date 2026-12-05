<?php

namespace Tests\Feature\BreedingChecks;

use App\Exceptions\BreedingCheckException;
use App\Models\Cattle;
use App\Models\Role;
use App\Models\User;
use App\Services\BreedingCheckService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * F9 spec §13, §17 T14 with two REAL database connections and committed data (no RefreshDatabase).
 * A family correction (F8 holds the herd lock and changes a grandparent, not committed yet) overlaps a service being
 * recorded with an older review. The recording must wait for the herd lock, then see the new family and refuse.
 */
class RecordingConcurrencyTest extends TestCase
{
    private ?User $farmer = null;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Artisan::call('migrate', ['--force' => true]);
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        $this->farmer = User::factory()->create(['phone' => '0175'.random_int(1000000, 9999999)]);
        $this->farmer->roles()->attach(Role::where('slug', Role::FARMER)->value('id'));
    }

    protected function tearDown(): void
    {
        DB::connection('second')->rollBack(0);
        DB::disconnect('second');
        if ($this->farmer) {
            $ids = Cattle::where('farmer_id', $this->farmer->id)->pluck('id');
            Cattle::whereIn('id', $ids)->update(['mother_id' => null, 'father_id' => null]);
            Cattle::whereIn('id', $ids)->delete();
            $this->farmer->roles()->detach();
            $this->farmer->delete();
        }
        parent::tearDown();
    }

    private function animal(string $sex): Cattle
    {
        return Cattle::factory()->for($this->farmer, 'farmer')->unknownAge()->create(['sex' => $sex, 'submission_token' => (string) Str::uuid()])->fresh();
    }

    public function test_t14_a_family_change_and_a_recording_cannot_both_use_the_old_family(): void
    {
        $grandsire = $this->animal('male');
        $mother = $this->animal('female');
        $mother->forceFill(['father_id' => $grandsire->id])->save();
        $cow = $this->animal('female');
        $cow->forceFill(['mother_id' => $mother->id])->save();
        $bull = $this->animal('male');
        $service = app(BreedingCheckService::class);
        $reviewed = $service->assess($cow->fresh(), $bull)['digest'];

        // Writer 1: the farmer links the bull's father to the cow's grandsire (F8 takes the herd lock first). Not committed.
        $second = DB::connection('second');
        $second->beginTransaction();
        $second->table('users')->where('id', $this->farmer->id)->lockForUpdate()->first();
        $second->table('cattle')->where('id', $bull->id)->update(['father_id' => $grandsire->id, 'version' => $bull->version + 1]);

        // Writer 2: recording a service with the older review must wait for the same lock…
        $record = fn () => DB::transaction(fn () => $service->confirmForRecording($this->farmer, $cow->fresh(), $bull->fresh(), $reviewed, acknowledged: true));
        try {
            $record();
            $this->fail('the recording should have waited for the herd lock');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
        }

        // …and once the correction is committed, it sees the shared grandsire and refuses the old review.
        $second->commit();
        try {
            $record();
            $this->fail('the old review must not be used');
        } catch (BreedingCheckException $e) {
            $this->assertSame(BreedingCheckException::CHANGED, $e->reason);
            $this->assertTrue($e->result['related'], 'the fresh result shows the new relationship');
        }
    }
}
