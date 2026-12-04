<?php

namespace Tests\Feature\AnimalHealth;

use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** F17 T5: the animal photo is private. Every request is sent directly, as an attacker would. */
class AnimalHealthPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    public function test_the_owner_gets_the_private_photo_with_safe_headers_and_it_is_not_in_a_public_folder(): void
    {
        $record = AnimalHealthRecord::factory()->withPhoto()->completed()->create();

        $response = $this->actingAs($record->farmer)->get(route('guidance.animal-health.photo', $record));

        $response->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $cache = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('no-store', $cache);
        $this->assertSame(Storage::disk('local')->get($record->photo_path), $response->getContent());
        $this->assertSame((string) strlen($response->getContent()), $response->headers->get('Content-Length'));
        $this->assertFileDoesNotExist(public_path($record->photo_path));
        $this->assertFileDoesNotExist(public_path('storage'));
    }

    public function test_guests_non_farmers_and_other_farmers_cannot_get_the_photo(): void
    {
        $record = AnimalHealthRecord::factory()->withPhoto()->create(['animal_label' => 'Secret Lali']);

        $this->get(route('guidance.animal-health.photo', $record))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->withRoles(Role::VETERINARIAN, Role::BUYER)->create())->get(route('guidance.animal-health.photo', $record))->assertForbidden();
        $this->actingAs(User::factory()->withRoles(Role::FARMER)->create())->get(route('guidance.animal-health.photo', $record))
            ->assertNotFound()
            ->assertDontSee('Secret Lali');
    }

    public function test_a_record_without_a_photo_or_with_a_missing_file_answers_not_found(): void
    {
        $none = AnimalHealthRecord::factory()->create();
        $lost = AnimalHealthRecord::factory()->withPhoto()->create();
        Storage::disk('local')->delete($lost->photo_path);

        $this->actingAs($none->farmer)->get(route('guidance.animal-health.photo', $none))->assertNotFound();
        $this->actingAs($lost->farmer)->get(route('guidance.animal-health.photo', $lost))->assertNotFound();
    }

    public function test_a_record_without_a_photo_shows_no_broken_image(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->create();

        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertOk()
            ->assertSee('No photo was added.')
            ->assertDontSee('<img', false)
            ->assertDontSee(route('guidance.animal-health.photo', $record), false);
    }

    public function test_a_stored_photo_is_never_changed_by_viewing_it(): void
    {
        $record = AnimalHealthRecord::factory()->withPhoto()->completed()->create();
        $bytes = Storage::disk('local')->get($record->photo_path);

        $this->actingAs($record->farmer)->get(route('guidance.animal-health.photo', $record))->assertOk();
        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))->assertOk();

        $this->assertSame($bytes, Storage::disk('local')->get($record->photo_path));
        Http::assertNothingSent();
    }
}
