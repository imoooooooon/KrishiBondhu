<?php

namespace Tests\Feature\BreedingChecks;

use App\Exceptions\BreedingCheckException;
use App\Services\BreedingCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * F9 spec §13, §17 T12, T13, T17: the contract the F7 service form must call before recording a service.
 * F7 (insemination records, Sajedul) is not built, so this is tested directly, inside a transaction as F7 would run it.
 */
class RecordingContractTest extends TestCase
{
    use BreedingHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function service(): BreedingCheckService
    {
        return app(BreedingCheckService::class);
    }

    public function test_t12_warnings_need_acknowledgement_and_the_summary_records_who_reviewed_them(): void
    {
        $farmer = $this->farmer();
        $father = $this->bull($farmer);
        $cow = $this->link($this->cow($farmer), null, $father);
        $bull = $this->link($this->bull($farmer), null, $father);
        $reviewed = $this->service()->assess($cow, $bull)['digest'];

        // Sent without the confirmation: refused, and the fresh result comes back to show again.
        try {
            DB::transaction(fn () => $this->service()->confirmForRecording($farmer, $cow, $bull, $reviewed, acknowledged: false));
            $this->fail('warnings must be acknowledged');
        } catch (BreedingCheckException $e) {
            $this->assertSame([BreedingCheckException::NEEDS_ACKNOWLEDGEMENT, true], [$e->reason, $e->result['related']]);
        }

        $summary = DB::transaction(fn () => $this->service()->confirmForRecording($farmer, $cow, $bull, $reviewed, acknowledged: true));
        $this->assertSame([1, 3, 'linked', false, 1, true, true, $farmer->id], [$summary['rule_version'], $summary['depth'], $summary['sire_mode'],
            $summary['direct_related'], $summary['shared_ancestor_count'], $summary['cow_incomplete'], $summary['sire_incomplete'], $summary['acknowledged_by']]);
        $this->assertSame(['shared_ancestor', 'cow_records_missing', 'sire_records_missing'], $summary['reason_codes']);
        $this->assertArrayNotHasKey('shared', $summary, 'the stored summary has no names or paths');

        // A clean, complete pair needs no acknowledgement.
        $clean = [$this->fullFamily($this->cow($farmer)), $this->fullFamily($this->bull($farmer))];
        $digest = $this->service()->assess(...$clean)['digest'];
        $summary = DB::transaction(fn () => $this->service()->confirmForRecording($farmer, ...[...$clean, $digest, false]));
        $this->assertSame([[], null], [$summary['reason_codes'], $summary['acknowledged_by']]);
    }

    public function test_t13_changed_records_or_a_changed_sire_need_a_new_review(): void
    {
        $farmer = $this->farmer();
        $cow = $this->fullFamily($this->cow($farmer));
        $bull = $this->fullFamily($this->bull($farmer));
        $before = $this->service()->assess($cow, $bull);

        // Swap one great-grandparent for another fresh animal: no headline or count changes, the evidence does.
        $this->link($this->at($cow, ['mother', 'father']), $this->cow($farmer));
        $after = $this->service()->assess($cow, $bull);
        $this->assertSame([$before['related'], $before['complete']], [$after['related'], $after['complete']]);
        $this->assertNotSame($before['digest'], $after['digest']);

        try {
            DB::transaction(fn () => $this->service()->confirmForRecording($farmer, $cow, $bull, $before['digest'], acknowledged: true));
            $this->fail('the old review must not authorise new evidence');
        } catch (BreedingCheckException $e) {
            $this->assertSame(BreedingCheckException::CHANGED, $e->reason);
            $this->assertSame('Records changed. Review this check again.', $e->getMessage());
        }

        // No review at all (a direct POST to the save step): also refused.
        $this->expectException(BreedingCheckException::class);
        DB::transaction(fn () => $this->service()->confirmForRecording($farmer, $cow, $bull, null, acknowledged: true));
    }

    public function test_t17_a_review_is_bound_to_its_login_pair_and_time(): void
    {
        $farmer = $this->farmer();
        $cow = $this->cow($farmer);
        $bull = $this->bull($farmer);
        $session = $this->app['session.store'];
        $result = $this->service()->assess($cow, $bull);
        $token = $this->service()->rememberReview($session, $farmer, $result, $bull);

        $this->assertSame($result['digest'], $this->service()->reviewedDigest($session, $farmer, $token, $cow, $bull));
        $this->assertNull($this->service()->reviewedDigest($session, $this->farmer(), $token, $cow, $bull), 'another login');
        $this->assertNull($this->service()->reviewedDigest($session, $farmer, $token, $this->cow($farmer), $bull), 'another cow');
        $this->assertNull($this->service()->reviewedDigest($session, $farmer, $token, $cow, 'S-018'), 'another sire');
        $this->assertNull($this->service()->reviewedDigest($session, $farmer, null, $cow, $bull), 'no token');

        // External references: the same text in other spacing or case is the same input, a different text is not.
        $external = $this->service()->assess($cow, 'Demo Semen 09');
        $t = $this->service()->rememberReview($session, $farmer, $external, 'Demo Semen 09');
        $this->assertNotNull($this->service()->reviewedDigest($session, $farmer, $t, $cow, '  demo   semen 09 '));
        $this->assertNull($this->service()->reviewedDigest($session, $farmer, $t, $cow, 'Demo Semen 10'));

        Carbon::setTestNow(now()->addMinutes(BreedingCheckService::REVIEW_MINUTES + 1));
        $this->assertNull($this->service()->reviewedDigest($session, $farmer, $token, $cow, $bull), 'expired');
        Carbon::setTestNow();
    }

    public function test_the_page_stores_a_review_for_the_recording_step(): void
    {
        $farmer = $this->farmer();
        $cow = $this->cow($farmer);
        $bull = $this->bull($farmer);

        $response = $this->actingAs($farmer)->post(route('breeding-check.store'), ['cow_id' => $cow->id, 'sire_mode' => 'linked', 'sire_id' => $bull->id]);
        $token = $response->viewData('reviewToken');

        $this->assertSame($response->viewData('result')['digest'], $this->service()->reviewedDigest($this->app['session.store'], $farmer, $token, $cow, $bull));
    }
}
