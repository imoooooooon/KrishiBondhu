<?php

namespace Tests\Feature\Complaints;

use App\Models\Complaint;
use App\Models\ComplaintUpdate;
use App\Models\FarmJob;
use App\Models\Role;
use App\Models\User;
use App\Services\ComplaintService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * F22: two administrators saving the same complaint at the same moment, on the real MySQL test database with committed
 * data (no RefreshDatabase: its open transaction would hide each connection's rows from the other). Everything this
 * test creates is deleted in tearDown.
 *
 * The first administrator's request runs in a SEPARATE PHP process (tests/Feature/WorkerBooking/hold_lock.php): it locks
 * the complaint row, writes its response and version 2, waits 1.5 seconds, then commits. Meanwhile the app's own
 * request, from a form opened at version 1, must WAIT for that lock and then refuse, keeping the first response.
 * Without the row lock the app would read version 1, pass the check and overwrite the status (checked on purpose,
 * docs/features/F22-job-complaints.md §10).
 */
class ComplaintConcurrencyTest extends TestCase
{
    private const HOLD_MS = 1500;

    /** @var list<User> */
    private array $users = [];

    private ?FarmJob $job = null;

    /** @var array{0: resource, 1: array<int, resource>}|null */
    private ?array $other = null;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--force' => true]); // no-op when the test database is already migrated
        DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
        $this->job = FarmJob::factory()->for($this->user(Role::FARMER), 'farmer')->create()->fresh();
    }

    protected function tearDown(): void
    {
        $this->finishOtherRequest();
        if ($this->job) {
            $ids = Complaint::where('farm_job_id', $this->job->id)->pluck('id');
            ComplaintUpdate::whereIn('complaint_id', $ids)->delete();
            Complaint::whereKey($ids)->delete();
            $this->job->delete();
        }
        foreach (array_reverse($this->users) as $user) {
            $user->roles()->detach();
            $user->delete();
        }
        parent::tearDown();
    }

    public function test_a_second_administrator_saving_at_the_same_moment_is_refused_and_the_first_answer_is_kept(): void
    {
        [$complaint] = app(ComplaintService::class)->submit($this->job->farmer, $this->job, null, 'Worker left early', 'Two workers left at noon.', (string) Str::uuid());
        [$first, $second] = [$this->user(Role::ADMIN), $this->user(Role::ADMIN)];

        // The first administrator resolves it: lock, history row, new status and version; commits 1.5 s later.
        $this->startOtherRequest([
            ['SELECT id FROM complaints WHERE id = ? FOR UPDATE', [$complaint->id]],
            ['INSERT INTO complaint_updates (complaint_id, actor_id, from_status, to_status, response, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
                [$complaint->id, $first->id, 'submitted', 'resolved', 'Both workers agreed to a half-day wage.']],
            ['UPDATE complaints SET status = ?, version = 2, resolved_at = NOW() WHERE id = ?', ['resolved', $complaint->id]],
        ]);

        // The second administrator's form was opened at version 1.
        $started = microtime(true);
        try {
            app(ComplaintService::class)->respond($second, $complaint, 1, Complaint::STATUS_UNDER_REVIEW, 'Looking into it.');
            $this->fail('the stale update must be refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('version', $e->errors());
        }
        $this->finishOtherRequest();
        $this->assertGreaterThan(1.0, microtime(true) - $started, 'the app did not wait for the other request\'s lock');

        $this->assertSame([Complaint::STATUS_RESOLVED, 2], [$complaint->fresh()->status, $complaint->fresh()->version]);
        $this->assertSame([null, 'Both workers agreed to a half-day wage.'], $complaint->updates()->pluck('response')->all());
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['phone' => '017'.random_int(10000000, 99999999)]);
        $user->roles()->attach(Role::where('slug', $role)->value('id'));

        return $this->users[] = $user;
    }

    private function startOtherRequest(array $statements): void
    {
        $db = config('database.connections.'.config('database.default'));
        $this->assertSame('krishibondhu_test', $db['database'], 'the race test must only ever touch the test database');
        $dsn = empty($db['unix_socket'])
            ? "mysql:host={$db['host']};port={$db['port']};dbname={$db['database']};charset=utf8mb4"
            : "mysql:unix_socket={$db['unix_socket']};dbname={$db['database']};charset=utf8mb4";

        $process = proc_open([PHP_BINARY, base_path('tests/Feature/WorkerBooking/hold_lock.php')], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        fwrite($pipes[0], json_encode(['dsn' => $dsn, 'username' => $db['username'], 'password' => (string) $db['password'],
            'hold_ms' => self::HOLD_MS, 'statements' => $statements], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $this->other = [$process, $pipes];

        // Read stderr only on failure: reading it waits until the helper exits, which would spoil the race.
        if (fgets($pipes[1]) !== "LOCKED\n") {
            $this->fail('helper failed: '.stream_get_contents($pipes[2]));
        }
    }

    private function finishOtherRequest(): void
    {
        if ($this->other === null) {
            return;
        }
        [$process, $pipes] = $this->other;
        $this->other = null;
        $rest = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        proc_close($process);
        $this->assertSame("COMMITTED\n", $rest, 'helper failed: '.$errors);
    }
}
