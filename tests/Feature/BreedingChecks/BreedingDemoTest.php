<?php

namespace Tests\Feature\BreedingChecks;

use App\Models\Cattle;
use App\Services\BreedingCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** F9 spec §19, §17 T20: the demo herd gives the documented results, and a rerun keeps a link cleared by hand. */
class BreedingDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $image = imagecreatetruecolor(64, 40);
        ob_start();
        imagejpeg($image);
        Http::fake(['images.unsplash.com/*' => Http::response(ob_get_clean(), 200, ['Content-Type' => 'image/jpeg'])]);
    }

    public function test_the_demo_pairs_show_the_documented_findings(): void
    {
        $this->artisan('kb:demo-cattle', ['action' => 'seed'])->expectsOutputToContain('Breeding check:')->assertSuccessful();
        $named = fn (string $n) => Cattle::where('nickname', $n)->sole();
        [$moni, $badshah, $sultan] = [$named('Moni'), $named('Badshah'), $named('Sultan')];
        $checks = app(BreedingCheckService::class);

        // A: Sultan in both families, and Badshah's mother missing.
        $a = $checks->assess($moni, $badshah);
        $this->assertSame([$sultan->id, [['father'], ['mother', 'father']], [['father']]], [$a['shared'][0]['ancestor_id'], $a['shared'][0]['cow_paths'], $a['shared'][0]['sire_paths']]);
        $this->assertContains(['path' => ['mother'], 'state' => 'unknown'], $a['sire_gaps']);

        // B: Sultan is Moni's father. C: an external reference.
        $this->assertSame([['who' => 'sire', 'path' => ['father']], ['who' => 'sire', 'path' => ['mother', 'father']]], $checks->assess($moni, $sultan)['direct']);
        $this->assertTrue($checks->assess($moni, 'DEMO-SEMEN-09')['sire_external']);

        // A link cleared by hand is not put back by a later run.
        $badshah->forceFill(['father_id' => null, 'version' => $badshah->version + 1])->save();
        $this->artisan('kb:demo-cattle', ['action' => 'seed'])->assertSuccessful();
        $this->assertNull($badshah->fresh()->father_id);
    }
}
