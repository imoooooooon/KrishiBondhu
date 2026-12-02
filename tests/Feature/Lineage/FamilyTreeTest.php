<?php

namespace Tests\Feature\Lineage;

use App\Models\Cattle;
use App\Services\LineageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** F8 spec §17 A09–A11, A14, A16–A18: loops, the three-generation reader, calves, F6 guards and the page. */
class FamilyTreeTest extends TestCase
{
    use LineageHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @return array<string, array{state: string, id: ?int}> path => state and id, from the reader */
    private function readTree(Cattle $root): array
    {
        return collect(app(LineageService::class)->ancestors($root)['positions'])
            ->mapWithKeys(fn ($p) => [implode('.', $p['path']) => ['state' => $p['state'], 'id' => $p['cattle_id']]])->all();
    }

    public function test_a09_a_loop_is_refused_even_far_beyond_the_three_generations_shown(): void
    {
        $karim = $this->farmer();
        // A chain of five cows with unknown ages: e1 is the mother of e2, … e4 is the mother of e5.
        $chain = collect(range(1, 5))->map(fn ($i) => Cattle::factory()->for($karim, 'farmer')->unknownAge()->create(['sex' => 'female', 'nickname' => "e{$i}"]));
        for ($i = 1; $i < 5; $i++) {
            $this->setParents($chain[$i], $chain[$i - 1]);
        }

        // Making e5 the mother of e1 would close a loop four generations up.
        $this->putParents($karim, $chain[0]->fresh(), ['link', $chain[4]->id])
            ->assertSessionHasErrors(['mother' => 'e5 is already a descendant of this animal, so it cannot also be its parent.']);
        $this->assertNull($chain[0]->fresh()->mother_id);

        // An unrelated, valid parent still works.
        $other = Cattle::factory()->for($karim, 'farmer')->unknownAge()->create(['sex' => 'female']);
        $this->putParents($karim, $chain[0]->fresh(), ['link', $other->id])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $chain[0]->fresh()->mother_id);
    }

    public function test_a10_a_shared_ancestor_shows_on_both_paths_and_corrupt_loops_end_safely(): void
    {
        $karim = $this->farmer();
        $sultan = $this->bull($karim, 4000, ['nickname' => 'Sultan']);
        $bulbuli = $this->setParents($this->cow($karim, 2600, ['nickname' => 'Bulbuli']), null, $sultan);
        $moni = $this->setParents($this->cow($karim, 1650, ['nickname' => 'Moni']), $bulbuli, $sultan);
        $calf = $this->setParents($this->cow($karim, 20), $moni);

        $tree = $this->readTree($calf);
        $this->assertSame($sultan->id, $tree['mother.father']['id']);
        $this->assertSame($sultan->id, $tree['mother.mother.father']['id'], 'the same bull is reached by two paths');
        $this->actingAs($karim)->get(route('cattle.family-tree', $calf))->assertOk()
            ->assertSee('Mother’s father', false)->assertSee('Mother’s mother’s father', false);
        $this->assertSame(2, substr_count($this->actingAs($karim)->get(route('cattle.family-tree', $calf))->getContent(), $sultan->displayId()));

        // Bad data written behind the app's back: x is its own grandmother. The reader stops, the page still works.
        $x = $this->cow($karim, 900);
        $y = $this->cow($karim, 800);
        DB::table('cattle')->where('id', $x->id)->update(['mother_id' => $y->id]);
        DB::table('cattle')->where('id', $y->id)->update(['mother_id' => $x->id]);
        $tree = $this->readTree($x->fresh());
        $this->assertSame(['state' => 'linked', 'id' => $y->id], $tree['mother']);
        $this->assertSame(['state' => 'unavailable', 'id' => null], $tree['mother.mother']);
        $this->assertArrayNotHasKey('mother.mother.mother', $tree);
        $this->actingAs($karim)->get(route('cattle.family-tree', $x))->assertOk()->assertSee('Record unavailable');

        // Linking a new parent whose ancestry contains that loop is blocked with a repair message.
        $z = $this->cow($karim, 100);
        $this->putParents($karim, $z, ['link', $y->id])->assertSessionHasErrors(['mother' => 'The recorded ancestry of '.$y->title().' contains a loop or a missing record. Correct those parent links first.']);
        // Clearing a bad link stays possible.
        $this->putParents($karim, $x->fresh(), 'clear')->assertSessionHasNoErrors();
        $this->assertNull($x->fresh()->mother_id);
    }

    public function test_a11_three_generations_with_external_and_missing_branches_and_no_fourth(): void
    {
        $karim = $this->farmer();
        $g4 = $this->cow($karim, 6000, ['nickname' => 'TooFar']);
        $ggm = $this->setParents($this->cow($karim, 5000, ['nickname' => 'GreatGranny']), $g4);
        $gm = $this->setParents($this->cow($karim, 3000, ['nickname' => 'Granny', 'father_details' => 'Unknown bull']), $ggm);
        $mother = $this->setParents($this->cow($karim, 1650, ['nickname' => 'Mum']), $gm);
        $calf = $this->setParents($this->cow($karim, 20, ['father_details' => 'Demo semen batch S-018']), $mother);

        $tree = $this->readTree($calf);
        $this->assertSame(['mother', 'father', 'mother.mother', 'mother.father', 'mother.mother.mother', 'mother.mother.father'], array_keys($tree));
        $this->assertSame('external', $tree['father']['state'], 'an external sire ends its branch');
        $this->assertSame('unknown', $tree['mother.father']['state']);
        $this->assertSame(['state' => 'linked', 'id' => $ggm->id], $tree['mother.mother.mother']);
        $this->assertSame('external', $tree['mother.mother.father']['state']);

        $this->actingAs($karim)->get(route('cattle.family-tree', $calf))->assertOk()
            ->assertSeeInOrder(['Parents', 'Mum', 'Demo semen batch S-018', 'Grandparents', 'Granny', 'Great-grandparents', 'GreatGranny', 'Recorded calves'])
            ->assertDontSee('TooFar');

        // The F9 contract: the same reader at a smaller depth, with structured ids and paths only.
        $one = app(LineageService::class)->ancestors($calf, 1);
        $this->assertSame(1, $one['depth']);
        $this->assertSame([['mother'], ['father']], array_column($one['positions'], 'path'));
        $this->assertSame([$mother->id, null], array_column($one['positions'], 'cattle_id'));
        $this->assertSame(3, app(LineageService::class)->ancestors($calf, 9)['depth'], 'depth is capped at 3');
    }

    public function test_a11_no_parents_recorded_shows_two_slots_and_an_invitation(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20);

        $this->actingAs($karim)->get(route('cattle.family-tree', $calf))->assertOk()
            ->assertSee('No parents are recorded yet.')
            ->assertDontSee('Grandparents');
    }

    public function test_a14_f6_edits_cannot_break_recorded_links(): void
    {
        $karim = $this->farmer();
        $moni = $this->cow($karim, 1650, ['nickname' => 'Moni']);
        $sultan = $this->bull($karim, 4000);
        $calf = $this->setParents($this->cow($karim, 300), $moni, $sultan);
        $edit = fn (Cattle $c, array $extra) => array_merge(['operation' => 'save', 'version' => $c->fresh()->version, 'nickname' => $c->nickname,
            'sex' => $c->sex, 'breed_known' => 'no', 'age_update' => 'keep'], $extra);

        // The mother cannot become male or unknown; the father cannot become female.
        $this->actingAs($karim)->patch(route('cattle.update', $moni), $edit($moni, ['sex' => 'male']))->assertSessionHasErrors('sex');
        $this->actingAs($karim)->patch(route('cattle.update', $moni), $edit($moni, ['sex' => 'unknown']))->assertSessionHasErrors('sex');
        $this->actingAs($karim)->patch(route('cattle.update', $sultan), $edit($sultan, ['sex' => 'female']))->assertSessionHasErrors('sex');

        // Birth dates: the mother cannot be "born" after her calf; the calf cannot be born before its mother.
        $this->actingAs($karim)->patch(route('cattle.update', $moni), $edit($moni, ['age_update' => 'replace', 'age_basis' => 'exact', 'birth_date' => $this->day(-200)]))
            ->assertSessionHasErrors('birth_date');
        $this->actingAs($karim)->patch(route('cattle.update', $calf), $edit($calf, ['age_update' => 'replace', 'age_basis' => 'exact', 'birth_date' => $this->day(-1700)]))
            ->assertSessionHasErrors('birth_date');
        $this->assertSame([1, 1, 1], [$moni->fresh()->version, $sultan->fresh()->version, $calf->fresh()->version]);

        // An estimated age reveals nothing impossible, and ordinary edits still work.
        $this->actingAs($karim)->patch(route('cattle.update', $calf), $edit($calf, ['age_update' => 'replace', 'age_basis' => 'estimated', 'estimate_years' => '0', 'estimate_months' => '6']))
            ->assertSessionHasNoErrors();
        $this->actingAs($karim)->patch(route('cattle.update', $moni), $edit($moni, ['nickname' => 'Moni Rani']))->assertSessionHasNoErrors();
        $this->assertSame(['Moni Rani', 'female', $moni->id, $sultan->id], [$moni->fresh()->nickname, $moni->fresh()->sex, $calf->fresh()->mother_id, $calf->fresh()->father_id]);
    }

    public function test_a16_calves_are_paged_labelled_and_limited_to_the_herd(): void
    {
        $karim = $this->farmer();
        $moni = $this->cow($karim, 3000);
        $sultan = $this->bull($karim, 4000);
        $calves = collect(range(1, 13))->map(fn ($i) => $this->setParents($this->cow($karim, 100 + $i, ['nickname' => "Calf {$i}"]), $moni, $i === 1 ? $sultan : null));
        $calves[1]->forceFill(['archived_at' => now()])->save();
        // Another farmer's animal pointing at Moni's id (bad data) must never show.
        $salma = $this->farmer();
        DB::table('cattle')->where('id', $this->cow($salma, 50, ['nickname' => 'Foreign'])->id)->update(['mother_id' => $moni->id]);

        $page1 = $this->actingAs($karim)->get(route('cattle.family-tree', $moni))->assertOk();
        $page2 = $this->actingAs($karim)->get(route('cattle.family-tree', [$moni, 'calves_page' => 2]))->assertOk();
        $ids = [...$page1->viewData('calves')->pluck('id')->all(), ...$page2->viewData('calves')->pluck('id')->all()];

        $this->assertCount(12, $page1->viewData('calves'));
        $this->assertEqualsCanonicalizing($calves->pluck('id')->all(), $ids, 'no duplicates, no foreign animals');
        $page1->assertSee('this animal is its mother')->assertSee('Archived')->assertDontSee('Foreign');
        $this->actingAs($karim)->get(route('cattle.family-tree', $sultan))->assertSee('this animal is its father')->assertSee('Calf 1');
    }

    public function test_a17_the_reader_uses_one_query_per_generation(): void
    {
        $karim = $this->farmer();
        $count = function (Cattle $root) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(LineageService::class)->ancestors($root);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $sparse = $this->setParents($this->cow($karim, 20), $this->cow($karim, 2000));
        // A full tree: 2 parents, 4 grandparents, 8 great-grandparents.
        $full = $this->cow($karim, 20);
        $build = function (Cattle $child, int $levels, int $age) use (&$build, $karim) {
            if ($levels === 0) {
                return;
            }
            $m = $this->cow($karim, $age);
            $f = $this->bull($karim, $age);
            $this->setParents($child, $m, $f);
            $build($m, $levels - 1, $age + 1500);
            $build($f, $levels - 1, $age + 1500);
        };
        $build($full, 3, 2000);

        $this->assertSame(1, $count($sparse->fresh()), 'parents found, nothing above them: 1 query');
        $this->assertSame(3, $count($full->fresh()), '14 ancestors, still one query per generation');
        $this->assertCount(14, array_filter(app(LineageService::class)->ancestors($full->fresh())['positions'], fn ($p) => $p['state'] === 'linked'));
    }

    public function test_a18_the_tree_and_editor_work_in_bangla(): void
    {
        $karim = $this->farmer();
        $karim->forceFill(['locale' => 'bn'])->save();
        $calf = $this->setParents($this->cow($karim, 20, ['father_details' => 'সিমেন S-018']), $this->cow($karim, 1650));

        $this->actingAs($karim)->get(route('cattle.family-tree', [$calf, 'edit' => 'parents']))->assertOk()
            ->assertSee('বংশতালিকা')
            ->assertSee('মা')
            ->assertSee('সিমেন S-018')
            ->assertSee($calf->displayId());
        $this->putParents($karim, $calf, ['link', $calf->id])->assertSessionHasErrors(['mother' => 'কোনো পশু নিজের মা-বাবা হতে পারে না।']);
    }

    public function test_the_profile_shows_linked_external_and_unknown_parents(): void
    {
        $karim = $this->farmer();
        $moni = $this->cow($karim, 1650, ['nickname' => 'Moni', 'archived_at' => now()]);
        $calf = $this->setParents($this->cow($karim, 20, ['father_details' => 'Semen S-12']), $moni);

        $this->actingAs($karim)->get(route('cattle.show', $calf))->assertOk()
            ->assertSee(route('cattle.show', $moni), false)->assertSee($moni->displayId())->assertSee('Archived')
            ->assertSee('Semen S-12')
            ->assertSee(route('cattle.family-tree', $calf), false);
        // The F6 edit page shows the parents read-only and links to the editor instead of text boxes.
        $this->actingAs($karim)->get(route('cattle.edit', $calf))->assertOk()
            ->assertSee('Manage parents')->assertDontSee('name="mother_details"', false);
    }
}
