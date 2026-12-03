<?php

namespace Tests\Feature\BreedingChecks;

use App\Models\Cattle;
use App\Services\BreedingCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * F9 spec §7, §9, §17 T01–T09, T18: the comparison on real F8 links. Shared ancestors at G1–G3, the G3 boundary,
 * direct relatives, missing records counted once per broken branch, identity (never names or text), archived
 * ancestors, a damaged loop, and a bounded number of queries.
 */
class BreedingCheckRulesTest extends TestCase
{
    use BreedingHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_t01_a_shared_parent_grandparent_and_great_grandparent_are_each_found_with_their_paths(): void
    {
        $farmer = $this->farmer();

        // G1: half-siblings by the same father.
        $father = $this->bull($farmer);
        $cow = $this->link($this->cow($farmer), null, $father);
        $bull = $this->link($this->bull($farmer), null, $father);
        $r = $this->check($cow, $bull);
        $this->assertSame([[$father->id, [['father']], [['father']]]], array_map(fn ($s) => [$s['ancestor_id'], $s['cow_paths'], $s['sire_paths']], $r['shared']));

        // G2 (the spec's example): cow → mother → father G; bull → father G.
        $g = $this->bull($farmer);
        $cow2 = $this->link($this->cow($farmer), $this->link($this->cow($farmer), null, $g));
        $bull2 = $this->link($this->bull($farmer), null, $g);
        $r = $this->check($cow2, $bull2);
        $this->assertSame([[$g->id, [['mother', 'father']], [['father']]]], array_map(fn ($s) => [$s['ancestor_id'], $s['cow_paths'], $s['sire_paths']], $r['shared']));
        $this->assertTrue($r['related']);

        // G3 on both sides: the cow's mother's mother's father is the bull's father's father's father.
        $old = $this->bull($farmer);
        $cow3 = $this->fullFamily($this->cow($farmer));
        $bull3 = $this->fullFamily($this->bull($farmer));
        $this->link($this->at($cow3, ['mother', 'mother']), null, $old);
        $this->link($this->at($bull3, ['father', 'father']), null, $old);
        $r = $this->check($cow3, $bull3);
        $this->assertSame([[$old->id, [['mother', 'mother', 'father']], [['father', 'father', 'father']]]], array_map(fn ($s) => [$s['ancestor_id'], $s['cow_paths'], $s['sire_paths']], $r['shared']));
        $this->assertTrue($r['complete'], 'both families are fully recorded to G3');
    }

    public function test_t02_a_common_ancestor_only_at_g4_is_outside_the_check_and_g3_is_not_a_gap(): void
    {
        $farmer = $this->farmer();
        $cow = $this->fullFamily($this->cow($farmer));
        $bull = $this->fullFamily($this->bull($farmer));
        $g4 = $this->bull($farmer);
        $this->link($this->at($cow, ['father', 'father', 'father']), null, $g4);
        $this->link($this->at($bull, ['mother', 'mother', 'mother']), null, $g4);

        $r = $this->check($cow, $bull);

        $this->assertSame([[], [], [], true, false, false], [$r['shared'], $r['cow_gaps'], $r['sire_gaps'], $r['complete'], $r['related'], $r['needs_acknowledgement']]);
    }

    public function test_t03_direct_relatives_are_found_even_without_a_shared_ancestor(): void
    {
        $farmer = $this->farmer();

        // The proposed bull is the cow's recorded father, and his own parents are unknown.
        $sire = $this->bull($farmer);
        $cow = $this->link($this->cow($farmer), null, $sire);
        $r = $this->check($cow, $sire);
        $this->assertSame([], $r['shared'], 'intersecting the two ancestor sets alone finds nothing here');
        $this->assertSame([['who' => 'sire', 'path' => ['father']]], $r['direct']);
        $this->assertSame(['mother', 'father'], $this->gapPaths($r['sire_gaps']), 'and his family is incomplete');

        // Reverse: the cow is the bull's mother.
        $mother = $this->cow($farmer);
        $son = $this->link($this->bull($farmer), $mother);
        $this->assertSame([['who' => 'cow', 'path' => ['mother']]], $this->check($mother, $son)['direct']);

        // At G3: the bull is the cow's mother's mother's father.
        $old = $this->bull($farmer);
        $cow3 = $this->fullFamily($this->cow($farmer));
        $this->link($this->at($cow3, ['mother', 'mother']), null, $old);
        $this->assertSame([['who' => 'sire', 'path' => ['mother', 'mother', 'father']]], $this->check($cow3, $old)['direct']);
    }

    public function test_t04_a_relationship_and_missing_records_are_reported_together(): void
    {
        $farmer = $this->farmer();
        $father = $this->bull($farmer);
        $cow = $this->link($this->cow($farmer), null, $father); // mother unknown
        $bull = $this->link($this->bull($farmer), null, $father);

        $r = $this->check($cow, $bull);
        $summary = app(BreedingCheckService::class)->summaryFor($r, owner: true);

        $this->assertTrue($r['related'] && ! $r['complete'] && $r['needs_acknowledgement']);
        $this->assertSame('Recorded relationship found', $summary['headline']);
        $this->assertContains('The cow’s mother is not recorded, so that branch ends here.', $summary['missing']);
        $this->assertStringContainsString('appears in both families: the cow’s father; the bull’s father.', $summary['relationship'][0]);
    }

    public function test_t05_an_ancestor_repeated_on_one_side_is_not_a_match_until_the_other_side_links_it(): void
    {
        $farmer = $this->farmer();
        $g = $this->bull($farmer);
        $cow = $this->link($this->cow($farmer), $this->link($this->cow($farmer), null, $g), $this->link($this->bull($farmer), null, $g));
        $bull = $this->bull($farmer);

        $this->assertSame([], $this->check($cow, $bull)['shared']);

        $this->link($bull, null, $g);
        $r = $this->check($cow, $bull);
        $this->assertCount(1, $r['shared'], 'one distinct shared ancestor');
        $this->assertSame([['father', 'father'], ['mother', 'father']], $r['shared'][0]['cow_paths'], 'both cow paths are kept');
    }

    public function test_t06_fully_recorded_disjoint_families_give_the_bounded_clean_result(): void
    {
        $farmer = $this->farmer();
        $r = $this->check($this->fullFamily($this->cow($farmer)), $this->fullFamily($this->bull($farmer)));
        $summary = app(BreedingCheckService::class)->summaryFor($r, owner: true);

        $this->assertSame([false, true, false], [$r['related'], $r['complete'], $r['needs_acknowledgement']]);
        $this->assertSame('No recorded relationship found within three generations', $summary['headline']);
        $this->assertSame([], $summary['missing']);
    }

    public function test_t07_a_missing_g1_parent_and_a_missing_g3_edge_are_one_gap_each(): void
    {
        $farmer = $this->farmer();
        // Cow: mother unknown (G1); father with a full family to G3 except the father's mother's father.
        $cow = $this->link($this->cow($farmer), null, $this->fullFamily($this->bull($farmer), 2));
        $this->at($cow, ['father', 'mother'])->forceFill(['father_id' => null])->save();

        $r = $this->check($cow, $this->fullFamily($this->bull($farmer)));

        $this->assertSame(['mother', 'father.mother.father'], $this->gapPaths($r['cow_gaps']),
            'the missing mother is ONE gap: no six invented gaps below her');
        $this->assertSame([], $r['sire_gaps']);
    }

    public function test_t07_gap_states_are_correct_and_the_external_sire_is_never_called_unrelated(): void
    {
        $farmer = $this->farmer();
        $father = $this->bull($farmer);
        $cow = $this->link($this->cow($farmer, ['mother_details' => 'Bought at Shibganj hat']), null, $father); // mother: text only

        $r = $this->check($cow, 'Demo semen batch S-018');
        $byPath = collect($r['cow_gaps'])->mapWithKeys(fn ($g) => [implode('.', $g['path']) => $g['state']])->all();

        $this->assertSame(['mother' => 'external', 'father.mother' => 'unknown', 'father.father' => 'unknown'], $byPath,
            'one gap where each branch ends: nothing invented below the missing mother');
        $this->assertSame([true, [], false, false], [$r['sire_external'], $r['sire_gaps'], $r['related'], $r['complete']]);
        $summary = app(BreedingCheckService::class)->summaryFor($r, owner: true);
        $this->assertSame('Family records are incomplete', $summary['headline']);
        $this->assertContains('The sire has no linked family record, so his family could not be compared.', $summary['missing']);
        $this->assertContains('The cow’s mother is recorded only as text, not as a linked animal, so that branch cannot be compared.', $summary['missing']);
    }

    public function test_t08_names_tags_and_semen_text_never_make_a_match(): void
    {
        $farmer = $this->farmer();
        $cow = $this->link($this->cow($farmer, ['father_details' => 'S-018']), $this->cow($farmer, ['nickname' => 'Lali', 'farm_tag' => 'T-9']));
        $bull = $this->link($this->bull($farmer), $this->cow($farmer, ['nickname' => 'Lali', 'farm_tag' => 'T-10'])); // same name, another animal

        $this->assertSame([[], []], [$this->check($cow, $bull)['shared'], $this->check($cow, 'S-018')['direct']]);
        $this->assertFalse($this->check($cow, 'S-018')['related'], 'the same semen text is still two unknown bulls');
    }

    public function test_t09_archived_ancestors_count_and_a_damaged_loop_ends_its_branch(): void
    {
        $farmer = $this->farmer();
        $g = $this->bull($farmer, ['archived_at' => now()]);
        $cow = $this->link($this->cow($farmer), null, $g);
        $bull = $this->link($this->bull($farmer), null, $g);
        $this->assertSame($g->id, $this->check($cow, $bull)['shared'][0]['ancestor_id'], 'an archived animal is still evidence');

        // Bad data: the cow's mother is recorded as her own calf's daughter (a loop). F8's reader stops there.
        $mother = $this->cow($farmer);
        $loop = $this->link($this->cow($farmer), $mother);
        DB::table('cattle')->where('id', $mother->id)->update(['mother_id' => $loop->id]);
        $r = $this->check($loop, $bull);
        $this->assertSame('unavailable', collect($r['cow_gaps'])->firstWhere('path', ['mother', 'mother'])['state']);
        $this->assertFalse($r['complete']);
    }

    public function test_t18_queries_follow_generations_not_the_number_of_animals(): void
    {
        $farmer = $this->farmer();
        $sparse = [$this->cow($farmer), 'S-1'];
        $full = [$this->fullFamily($this->cow($farmer)), $this->fullFamily($this->bull($farmer))];

        $count = function (array $pair) {
            $pair = array_map(fn ($x) => $x instanceof Cattle ? $x->fresh() : $x, $pair);
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(BreedingCheckService::class)->assess(...$pair);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $this->assertSame(0, $count($sparse), 'no parents: nothing to read');
        $this->assertSame(6, $count($full), 'three generations per animal, one query each, for 28 ancestors');
    }
}
