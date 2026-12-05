<?php

namespace Tests\Feature\Lineage;

use App\Models\Cattle;
use App\Models\Role;
use App\Models\User;
use App\Services\CattleService;
use App\Services\LineageService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * F8 spec §17 A13 and A14 with two REAL database connections and committed data (no RefreshDatabase here:
 * its open transaction would hide each connection's rows from the other). Everything this test creates is
 * deleted again in tearDown.
 *
 * The "first writer" is a second connection that holds the herd lock (the owner's users row) with an
 * uncommitted change. The app's writer on the default connection must wait for that lock, and after the
 * first writer commits, it must re-check the current data and refuse the conflicting change.
 */
class LineageConcurrencyTest extends TestCase
{
    private ?User $farmer = null;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Artisan::call('migrate', ['--force' => true]); // no-op when the test database is already migrated
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
        // Wait at most 1 second for a row lock on the app's connection, so a blocked write fails fast.
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        $this->farmer = User::factory()->create(['phone' => '0179'.random_int(1000000, 9999999)]);
        $this->farmer->roles()->attach(Role::where('slug', Role::FARMER)->value('id'));
    }

    protected function tearDown(): void
    {
        if ($this->farmer) {
            DB::connection('second')->rollBack(0);
            $ids = Cattle::where('farmer_id', $this->farmer->id)->pluck('id');
            Cattle::whereIn('id', $ids)->update(['mother_id' => null, 'father_id' => null]);
            Cattle::whereIn('id', $ids)->delete();
            $this->farmer->roles()->detach();
            $this->farmer->delete();
        }
        DB::disconnect('second');
        parent::tearDown();
    }

    private function unknownAgeCow(): Cattle
    {
        return Cattle::factory()->for($this->farmer, 'farmer')->unknownAge()->create(['sex' => 'female', 'submission_token' => (string) Str::uuid()]);
    }

    public function test_a13_opposite_links_on_two_connections_cannot_both_commit(): void
    {
        $a = $this->unknownAgeCow();
        $b = $this->unknownAgeCow();
        $second = DB::connection('second');

        // Writer 1 (second connection): takes the herd lock, makes A the mother of B, does NOT commit yet.
        $second->beginTransaction();
        $second->table('users')->where('id', $this->farmer->id)->lockForUpdate()->first();
        $second->table('cattle')->where('id', $b->id)->update(['mother_id' => $a->id, 'version' => 2]);

        // Writer 2 (the app): make B the mother of A. It must wait for the herd lock, so it times out.
        $blocked = false;
        try {
            app(LineageService::class)->updateParents($this->farmer, $a, ['action' => 'link', 'cattle_id' => $b->id], ['action' => 'keep'], 1);
        } catch (QueryException $e) {
            $blocked = str_contains($e->getMessage(), 'Lock wait timeout');
        }
        $this->assertTrue($blocked, 'the second writer had to wait for the herd lock');

        // Writer 1 commits. Writer 2 tries again on current data and is refused: B is now A's calf.
        $second->commit();
        try {
            app(LineageService::class)->updateParents($this->farmer, $a->fresh(), ['action' => 'link', 'cattle_id' => $b->id], ['action' => 'keep'], 1);
            $this->fail('the reverse link must be refused');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('is already a descendant of this animal', $e->errors()['mother'][0]);
        }

        // Final graph: exactly one valid link.
        $this->assertSame([null, $a->id], [$a->fresh()->mother_id, $b->fresh()->mother_id]);
    }

    public function test_a14_a_sex_change_racing_a_new_link_waits_and_is_then_refused(): void
    {
        $mother = $this->unknownAgeCow();
        $calf = $this->unknownAgeCow();
        $second = DB::connection('second');

        // Writer 1: links $mother as the calf's mother under the herd lock, not committed yet.
        $second->beginTransaction();
        $second->table('users')->where('id', $this->farmer->id)->lockForUpdate()->first();
        $second->table('cattle')->where('id', $calf->id)->update(['mother_id' => $mother->id, 'version' => 2]);

        // Writer 2 (F6 edit): change the mother's sex to male. It waits for the same herd lock.
        $edit = fn () => app(CattleService::class)->update($mother->fresh(), 1, ['sex' => 'male'], null, null);
        $blocked = false;
        try {
            $edit();
        } catch (QueryException $e) {
            $blocked = str_contains($e->getMessage(), 'Lock wait timeout');
        }
        $this->assertTrue($blocked);

        $second->commit();
        try {
            $edit();
            $this->fail('the sex change must be refused once the link exists');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sex', $e->errors());
        }

        $this->assertSame(['female', $mother->id], [$mother->fresh()->sex, $calf->fresh()->mother_id]);
    }
}
