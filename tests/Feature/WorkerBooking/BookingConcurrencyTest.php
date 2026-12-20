<?php

namespace Tests\Feature\WorkerBooking;

use App\Models\Booking;
use App\Models\FarmJob;
use App\Models\JobApplication;
use App\Models\Role;
use App\Models\User;
use App\Models\WageOffer;
use App\Models\WorkerGroup;
use App\Services\BookingLifecycleService;
use App\Services\WorkerBookingService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * F21 races on the real MySQL test database, with committed data (no RefreshDatabase: its open transaction would
 * hide each connection's rows from the other). Everything this test creates is deleted in tearDown.
 *
 * "Another request" runs in a SEPARATE PHP process (hold_lock.php): it takes the job-row lock the app takes first,
 * books workers or answers an offer, waits 1.5 seconds, then commits. Meanwhile the app's own request starts and must
 * WAIT for that lock inside its transaction, then continue on the rows as they are AFTER the commit. This is the real
 * race: if the app did not lock the job row (or read capacity with a plain, snapshot read) these tests fail, which was
 * checked by removing the locks on purpose (docs/features/F21-worker-booking.md §10).
 */
class BookingConcurrencyTest extends TestCase
{
    private const HOLD_MS = 1500;

    /** @var list<User> */
    private array $users = [];

    private ?FarmJob $job = null;

    private ?FarmJob $otherJob = null;

    /** @var array{0: resource, 1: array<int, resource>}|null the helper process and its pipes */
    private ?array $other = null;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--force' => true]); // no-op when the test database is already migrated
        DB::statement('SET SESSION innodb_lock_wait_timeout = 10'); // long enough to outlast the other request

        $this->job = FarmJob::factory()->for($this->user(Role::FARMER), 'farmer')->create(['required_workers' => 3])->fresh();
    }

    protected function tearDown(): void
    {
        $this->finishOtherRequest();
        foreach (array_filter([$this->job, $this->otherJob]) as $job) {
            $applicationIds = JobApplication::where('farm_job_id', $job->id)->pluck('id');
            Booking::where('farm_job_id', $job->id)->delete();
            WageOffer::whereIn('job_application_id', $applicationIds)->delete();
            DB::table('job_application_workers')->whereIn('job_application_id', $applicationIds)->delete();
            JobApplication::whereKey($applicationIds)->delete();
            WorkerGroup::whereIn('leader_id', array_map(fn (User $user) => $user->id, $this->users))->delete();
            $job->delete();
        }
        foreach (array_reverse($this->users) as $user) {
            $user->roles()->detach();
            $user->delete();
        }
        parent::tearDown();
    }

    public function test_two_confirmations_racing_for_the_last_places_cannot_overbook(): void
    {
        $first = $this->agreed(2);   // a group of 2
        $second = $this->agreed(2);  // another group of 2; the job needs only 3 workers

        // The other request confirms the first group (job lock, booking, status), and commits 1.5 s later.
        $this->startOtherRequest([
            ['SELECT id FROM farm_jobs WHERE id = ? FOR UPDATE', [$this->job->id]],
            $this->insertBooking($first, 2),
            ['UPDATE job_applications SET status = ? WHERE id = ?', ['confirmed', $first->id]],
        ]);

        // The app confirms the second group at the same time: it waits, then sees 2 booked and 1 place left.
        $started = microtime(true);
        try {
            app(WorkerBookingService::class)->confirm($this->job->farmer, $this->job, $second->id);
            $this->fail('the second group must not be booked');
        } catch (ValidationException $e) {
            $this->assertSame('Only 1 place(s) are left, but this application has 2 worker(s). Nothing was booked.', $e->errors()['booking'][0]);
        }
        $this->assertWaited($started);

        $this->assertSame([2, 1], [$this->job->bookedWorkers(), Booking::where('farm_job_id', $this->job->id)->count()]);
        $this->assertSame(JobApplication::STATUS_AGREED, $second->fresh()->status);
    }

    public function test_the_same_application_confirmed_from_two_tabs_is_booked_once(): void
    {
        $application = $this->agreed(1);

        $this->startOtherRequest([
            ['SELECT id FROM farm_jobs WHERE id = ? FOR UPDATE', [$this->job->id]],
            $this->insertBooking($application, 1),
            ['UPDATE job_applications SET status = ? WHERE id = ?', ['confirmed', $application->id]],
        ]);

        $started = microtime(true);
        try {
            app(WorkerBookingService::class)->confirm($this->job->farmer, $this->job, $application->id);
            $this->fail('the second confirmation must not create a booking');
        } catch (ValidationException $e) {
            $this->assertSame('This application is already confirmed. Nothing new was booked.', $e->errors()['booking'][0]);
        }
        $this->assertWaited($started);
        $this->assertSame(1, Booking::where('job_application_id', $application->id)->count());
    }

    public function test_an_accept_racing_a_counteroffer_is_refused_as_stale(): void
    {
        $service = app(WorkerBookingService::class);
        $worker = $this->user(Role::WORKER);
        $application = $service->apply($worker, $this->job, $this->daily('800'), null);
        $service->respond($this->job->farmer, $application, 'counter', $application->pendingOffer()->id, $this->daily('600'));
        $farmerOffer = $application->pendingOffer();

        // The worker counters again from one tab, in the app's lock order: job, application, then the offers.
        $this->startOtherRequest([
            ['SELECT id FROM farm_jobs WHERE id = ? FOR UPDATE', [$this->job->id]],
            ['SELECT id FROM job_applications WHERE id = ? FOR UPDATE', [$application->id]],
            ['UPDATE wage_offers SET status = ?, pending_slot = NULL, responded_by_id = ?, responded_at = NOW() WHERE id = ?',
                ['superseded', $worker->id, $farmerOffer->id]],
            ['INSERT INTO wage_offers (job_application_id, proposed_by_id, side, amount, wage_basis, status, pending_slot, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), NOW())', [$application->id, $worker->id, 'worker', '700.00', 'daily', 'pending']],
        ]);

        // …and accepts the farmer's 600 from another tab at the same moment: it waits, then finds the offer replaced.
        $started = microtime(true);
        try {
            $service->respond($worker, $application, 'accept', $farmerOffer->id);
            $this->fail('accepting a replaced offer must be refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('offer', $e->errors());
        }
        $this->assertWaited($started);

        $this->assertSame(JobApplication::STATUS_NEGOTIATING, $application->fresh()->status);
        $this->assertSame(WageOffer::STATUS_SUPERSEDED, $farmerOffer->fresh()->status);
        $this->assertSame('700.00', $application->fresh()->pendingOffer()->amount);
    }

    public function test_a_job_edit_racing_a_confirmation_cannot_cut_below_the_booking(): void
    {
        $application = $this->agreed(2);

        $this->startOtherRequest([
            ['SELECT id FROM farm_jobs WHERE id = ? FOR UPDATE', [$this->job->id]],
            $this->insertBooking($application, 2),
            ['UPDATE job_applications SET status = ? WHERE id = ?', ['confirmed', $application->id]],
        ]);

        // The farmer lowers "workers needed" to 1 in another tab (the F20 edit form) while the booking is being made.
        $started = microtime(true);
        $this->actingAs($this->job->farmer)->put(route('farmer.jobs.update', $this->job), [
            'title' => $this->job->title, 'description' => $this->job->description, 'work_type' => $this->job->work_type,
            'location' => $this->job->location, 'work_date' => $this->job->work_date->toDateString(), 'required_workers' => 1,
            'proposed_wage' => '700', 'wage_basis' => 'daily', 'unit_label' => '', 'meal_details' => '', 'transport_details' => '',
        ])->assertSessionHasErrors('required_workers');
        $this->assertWaited($started);

        $this->assertSame(3, $this->job->fresh()->required_workers);
    }

    public function test_two_farmers_cannot_book_the_same_worker_for_the_same_day_at_the_same_moment(): void
    {
        $service = app(WorkerBookingService::class);
        $this->otherJob = FarmJob::factory()->for($this->user(Role::FARMER), 'farmer')->create()->fresh(); // the same work date
        $worker = $this->user(Role::WORKER);
        [$here, $there] = array_map(function (FarmJob $job) use ($service, $worker) {
            $application = $service->apply($worker, $job, $this->daily('700'), null);

            return $service->respond($job->farmer, $application, 'accept', $application->pendingOffer()->id);
        }, [$this->job, $this->otherJob]);

        // The other farmer confirms first, in the app's lock order: their own job, then the people, then the booking.
        $this->startOtherRequest([
            ['SELECT id FROM farm_jobs WHERE id = ? FOR UPDATE', [$this->otherJob->id]],
            ['SELECT id FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE', [$this->otherJob->farmer_id, $worker->id]],
            $this->insertBooking($there, 1, $this->otherJob),
            ['UPDATE job_applications SET status = ? WHERE id = ?', ['confirmed', $there->id]],
        ]);

        // This farmer locks a different job row, so only the lock on the worker makes them wait and see that booking.
        $started = microtime(true);
        try {
            $service->confirm($this->job->farmer, $this->job, $here->id);
            $this->fail('the worker must not be booked twice for one day');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Already booked on another job on this date', $e->errors()['booking'][0]);
        }
        $this->assertWaited($started);

        $this->assertSame(0, $this->job->bookedWorkers());
        $this->assertSame(JobApplication::STATUS_AGREED, $here->fresh()->status);
    }

    public function test_both_sides_cancelling_at_the_same_moment_keeps_the_first_reason(): void
    {
        $application = $this->agreed(1);
        $booking = app(WorkerBookingService::class)->confirm($this->job->farmer, $this->job, $application->id);

        $this->startOtherRequest([
            ['SELECT id FROM farm_jobs WHERE id = ? FOR UPDATE', [$this->job->id]],
            ['UPDATE bookings SET status = ?, cancelled_by_id = ?, cancelled_at = NOW(), cancel_reason = ? WHERE id = ?',
                ['cancelled', $this->job->farmer_id, 'The farmer was first.', $booking->id]],
        ]);

        $started = microtime(true);
        try {
            app(BookingLifecycleService::class)->cancel($application->applicant, $booking, 'The worker was second.');
            $this->fail('a cancelled booking must not be cancelled again');
        } catch (ValidationException $e) {
            $this->assertSame('This booking was already cancelled.', $e->errors()['booking'][0]);
        }
        $this->assertWaited($started);
        $this->assertSame('The farmer was first.', $booking->fresh()->cancel_reason);
    }

    public function test_units_changed_while_they_are_being_confirmed_are_not_confirmed(): void
    {
        $service = app(BookingLifecycleService::class);
        $application = $this->agreed(1);
        $booking = app(WorkerBookingService::class)->confirm($this->job->farmer, $this->job, $application->id);
        $booking->forceFill(['wage_basis' => 'unit', 'unit_label' => 'bag', 'work_date' => FarmJob::today()])->save();
        $service->reportCompletion($application->applicant, $booking, '20');

        // The worker corrects 20 to 200 in the same moment as the farmer confirms the 20 on their page.
        $this->startOtherRequest([
            ['SELECT id FROM farm_jobs WHERE id = ? FOR UPDATE', [$this->job->id]],
            ['UPDATE bookings SET units_completed = 200 WHERE id = ?', [$booking->id]],
        ]);

        $started = microtime(true);
        try {
            $service->confirmCompletion($this->job->farmer, $booking, '20');
            $this->fail('a number the farmer never saw must not be confirmed');
        } catch (ValidationException $e) {
            $this->assertSame('The number of units was changed. Check it and confirm again.', $e->errors()['booking'][0]);
        }
        $this->assertWaited($started);
        $this->assertNull($booking->fresh()->final_wage);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['phone' => '017'.random_int(10000000, 99999999)]);
        $user->roles()->attach(Role::where('slug', $role)->value('id'));

        return $this->users[] = $user;
    }

    private function daily(string $amount): array
    {
        return ['amount' => $amount, 'wage_basis' => 'daily', 'unit_label' => null, 'task_scope' => null];
    }

    /** A committed application for $count workers whose wage the farmer accepted. */
    private function agreed(int $count): JobApplication
    {
        $service = app(WorkerBookingService::class);
        $leader = $this->user(Role::WORKER);
        if ($count === 1) {
            $application = $service->apply($leader, $this->job, $this->daily('700'), null);
        } else {
            $members = array_map(fn () => $this->user(Role::WORKER), range(1, $count - 1));
            $group = WorkerGroup::factory()->for($leader, 'leader')->withActiveMembers(...$members)->create();
            $application = $service->apply($leader, $this->job, $this->daily('700'), null, $group,
                array_map(fn (User $member) => $member->id, $members), true);
        }

        return $service->respond($this->job->farmer, $application, 'accept', $application->pendingOffer()->id);
    }

    /** @return array{0: string, 1: list<mixed>} the INSERT the other request's confirmation makes */
    private function insertBooking(JobApplication $application, int $headcount, ?FarmJob $job = null): array
    {
        $job ??= $this->job;

        return ['INSERT INTO bookings (job_application_id, farm_job_id, farmer_id, applicant_id, wage_offer_id, headcount, wage_amount,
                wage_basis, work_date, status, confirmed_at, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())', [
            $application->id, $job->id, $job->farmer_id, $application->applicant_id,
            $application->acceptedOffer()->id, $headcount, '700.00', 'daily', $job->work_date->toDateString(), 'confirmed',
        ]];
    }

    /** Start hold_lock.php with the test database's own connection and wait until it holds its locks. */
    private function startOtherRequest(array $statements): void
    {
        $db = config('database.connections.'.config('database.default'));
        $this->assertSame('krishibondhu_test', $db['database'], 'the race test must only ever touch the test database');
        $dsn = empty($db['unix_socket'])
            ? "mysql:host={$db['host']};port={$db['port']};dbname={$db['database']};charset=utf8mb4"
            : "mysql:unix_socket={$db['unix_socket']};dbname={$db['database']};charset=utf8mb4";

        $process = proc_open([PHP_BINARY, __DIR__.'/hold_lock.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        fwrite($pipes[0], json_encode(['dsn' => $dsn, 'username' => $db['username'], 'password' => (string) $db['password'],
            'hold_ms' => self::HOLD_MS, 'statements' => $statements], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $this->other = [$process, $pipes];

        // Read stderr only on failure: reading it waits until the helper exits, which would spoil the race.
        $line = fgets($pipes[1]);
        if ($line !== "LOCKED\n") {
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

    /** The app's request must have waited for the other request's commit (not raced past it). */
    private function assertWaited(float $started): void
    {
        $this->finishOtherRequest();
        $this->assertGreaterThan(1.0, microtime(true) - $started, 'the app did not wait for the other request\'s lock');
    }
}
