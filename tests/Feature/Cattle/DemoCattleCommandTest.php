<?php

namespace Tests\Feature\Cattle;

use App\Models\Cattle;
use App\Models\CattleHealthEntry;
use App\Models\CropListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** F6 spec §19: the demo command is local-only, repeatable, and its cleanup removes only what it made. */
class DemoCattleCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $image = imagecreatetruecolor(320, 200);
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();
        Http::fake(['images.unsplash.com/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg'])]);
    }

    public function test_seed_creates_the_fixture_set_once(): void
    {
        $this->artisan('kb:demo-cattle', ['action' => 'seed'])->assertSuccessful();

        $this->assertSame(14, Cattle::count()); // 12 F6 animals + Sultan (A-07, F8 family tree) + Badshah (A-08, F9 breeding check)
        $this->assertSame(1, Cattle::archived()->count());
        $this->assertSame(12, CattleHealthEntry::count()); // as listed in database/seeders/data/cattle-demo-fixtures.php
        $this->assertSame([8, 4, 2, 0], array_map(fn ($phone) => User::where('phone', $phone)->first()->cattle()->count(), ['01700000001', '01700000002', '01700000004', '01700000005']));
        Http::assertSentCount(12); // Sultan and Badshah reuse Raja's cached photo

        $this->artisan('kb:demo-cattle', ['action' => 'seed'])->assertSuccessful();
        $this->assertSame(14, Cattle::count(), 'a second run adds nothing');
        Http::assertSentCount(12); // photos are cached: no new downloads
    }

    public function test_seed_links_a_three_generation_family_once(): void
    {
        $this->artisan('kb:demo-cattle', ['action' => 'seed'])->expectsOutputToContain('Family tree:')->assertSuccessful();
        $named = fn (string $nickname) => Cattle::where('nickname', $nickname)->sole();
        [$chhoto, $moni, $bulbuli, $sultan] = [$named('Chhoto'), $named('Moni'), $named('Bulbuli'), $named('Sultan')];

        $this->assertSame([$moni->id, null, 'Demo semen batch S-018 (upazila AI centre)'], [$chhoto->mother_id, $chhoto->father_id, $chhoto->father_details]);
        $this->assertSame([$bulbuli->id, $sultan->id], [$moni->mother_id, $moni->father_id]);
        $this->assertSame($sultan->id, $bulbuli->father_id);
        $this->assertTrue($bulbuli->isArchived(), 'Bulbuli is archived again after her link');
        $this->assertSame([$sultan->id, null], [$named('Badshah')->father_id, $named('Badshah')->mother_id]); // F9 demo bull
        $this->assertSame($named('Raja')->id, $named('লালী')->father_id);
        $this->assertSame(['unknown', 'unknown'], [Cattle::where('farm_tag', 'T-05')->sole()->parentState('mother'), Cattle::where('farm_tag', 'T-05')->sole()->parentState('father')]);

        // A parent the developer clears by hand is not put back by a later run.
        $chhoto->forceFill(['mother_id' => null, 'version' => $chhoto->version + 1])->save();
        $this->artisan('kb:demo-cattle', ['action' => 'seed'])->expectsOutputToContain('already added once')->assertSuccessful();
        $this->assertNull($chhoto->fresh()->mother_id);
    }

    public function test_cleanup_is_a_dry_run_by_default_and_keeps_edited_records_and_other_data(): void
    {
        $this->artisan('kb:demo-cattle', ['action' => 'seed']);
        $karim = User::where('phone', '01700000001')->first();
        CropListing::factory()->for($karim, 'farmer')->create(); // F1 data on the same demo account
        $edited = Cattle::where('nickname', 'Moni')->first();
        $edited->forceFill(['nickname' => 'Moni (edited)', 'version' => $edited->version + 1])->save(); // a manual test edit
        $mine = Cattle::factory()->for($karim, 'farmer')->create(); // a record the developer added by hand

        $this->artisan('kb:demo-cattle', ['action' => 'cleanup'])->expectsOutputToContain('would be removed')->assertSuccessful();
        $this->assertSame(15, Cattle::count(), 'dry run changes nothing');

        $this->artisan('kb:demo-cattle', ['action' => 'cleanup', '--apply' => true])->expectsOutputToContain('changed during testing')->assertSuccessful();

        // The edited Moni is kept, and so are her recorded parents Bulbuli and Sultan (F8): her record must not break.
        $parents = [Cattle::where('nickname', 'Bulbuli')->value('id'), Cattle::where('nickname', 'Sultan')->value('id')];
        $this->assertEqualsCanonicalizing([$edited->id, $mine->id, ...$parents], Cattle::pluck('id')->all());
        $this->assertSame(1, CropListing::count(), 'F1 data is untouched');
        $this->assertNotNull(User::where('phone', '01700000001')->first(), 'accounts still in use are kept');
    }

    public function test_refuses_to_run_outside_local_development(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('kb:demo-cattle', ['action' => 'seed'])->assertFailed();
        $this->assertSame(0, Cattle::count());
        $this->assertSame(0, User::count());
    }
}
