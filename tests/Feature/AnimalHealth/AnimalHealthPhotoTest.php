<?php

namespace Tests\Feature\AnimalHealth;

use App\Exceptions\AiGuidanceException;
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

    public function test_the_page_shows_the_photo_through_the_private_route_and_never_the_storage_path(): void
    {
        $record = AnimalHealthRecord::factory()->withPhoto()->completed()->create();

        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertOk()
            ->assertSee('<img src="'.route('guidance.animal-health.photo', $record).'"', false)
            ->assertSee('Your photo. Only you can see it on this website.')
            ->assertDontSee($record->photo_path)
            ->assertDontSee(AnimalHealthRecord::PHOTO_DIRECTORY.'/');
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

    public function test_the_page_only_says_the_photo_may_be_sent_and_never_claims_it_was_sent(): void
    {
        $maySend = [
            AnimalHealthRecord::factory()->withPhoto()->completed()->create(),                 // an attempt was counted
            AnimalHealthRecord::factory()->withPhoto()->failed(AiGuidanceException::NOT_CONFIGURED)->create(), // failed before anything left the server
            AnimalHealthRecord::factory()->withPhoto()->create(),                              // no attempt yet
        ];
        foreach ($maySend as $record) {
            $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
                ->assertSee('When AI guidance is requested, this photo may be sent to an AI service (Google Gemini) together with your answers.')
                ->assertDontSee('was also sent')
                ->assertDontSee('was not sent');
        }
    }

    public function test_an_emergency_photo_says_it_was_not_sent_to_an_ai_service(): void
    {
        $record = AnimalHealthRecord::factory()->withPhoto()->skipped()->create();

        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('no AI guidance was requested and the photo was not sent to an AI service')
            ->assertDontSee('may be sent to an AI service');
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
