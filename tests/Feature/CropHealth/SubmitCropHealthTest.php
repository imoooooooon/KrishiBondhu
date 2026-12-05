<?php

namespace Tests\Feature\CropHealth;

use App\Exceptions\AiGuidanceException;
use App\Models\CropHealthRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\CropHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** F16: submitting a crop health check: validation, the private photo, duplicates and cleanup (no AI key here). */
class SubmitCropHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        // These tests are about saving a check. With no AI key, processing fails honestly without any HTTP call;
        // the AI behaviour itself is tested in CropHealthAiTest.
        config(['services.gemini.api_key' => null]);
    }

    private function farmer(): User
    {
        return User::factory()->withRoles(Role::FARMER)->create();
    }

    /** @return array<string, mixed> a complete, valid form */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'submission_token' => (string) Str::uuid(),
            'crop_name' => 'Boro rice',
            'crop_stage' => 'vegetative',
            'affected_part' => 'leaf',
            'spread' => 'patches',
            'description' => 'Brown spots with yellow edges on the lower leaves.',
            'photo' => UploadedFile::fake()->image('my rice.jpg', 800, 600),
        ], $overrides);
    }

    public function test_the_form_is_ready_with_a_server_made_token_and_a_privacy_notice(): void
    {
        $this->actingAs($this->farmer())->get(route('guidance.crop-health.create'))
            ->assertOk()
            ->assertSee('action="'.route('guidance.crop-health.store').'"', false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('name="submission_token"', false)
            ->assertSee('type="submit"', false)
            ->assertDontSee('<fieldset disabled', false)
            ->assertSee('Google Gemini')
            ->assertSee('Your name and phone number are not sent.');
    }

    public function test_a_valid_check_is_saved_as_waiting_with_a_private_photo_and_shown_honestly(): void
    {
        $farmer = $this->farmer();

        $response = $this->actingAs($farmer)->post(route('guidance.crop-health.store'), $this->form());

        $record = CropHealthRecord::sole();
        $response->assertRedirect(route('guidance.crop-health.show', $record));
        $this->assertSame([$farmer->id, 'en'], [$record->farmer_id, $record->locale]);
        $this->assertSame([CropHealthRecord::STATUS_FAILED, 1, AiGuidanceException::NOT_CONFIGURED], [$record->status, $record->attempt_count, $record->error_code]);
        $this->assertSame(['Boro rice', 'vegetative', 'leaf', 'patches'], [$record->crop_name, $record->crop_stage, $record->affected_part, $record->spread]);
        $this->assertNull($record->guidance);

        // Private disk, own folder, a generated name (not "my rice.jpg"), and only the display image is kept.
        $this->assertMatchesRegularExpression('#^crop-health-photos/[0-9a-f]{32}-display\.jpg$#', $record->photo_path);
        $this->assertSame([$record->photo_path], Storage::disk('local')->allFiles());
        $this->assertFileDoesNotExist(public_path($record->photo_path));

        $this->actingAs($farmer)->get(route('guidance.crop-health.show', $record))
            ->assertOk()
            ->assertSee('Guidance could not be generated')
            ->assertSee('The AI guidance service is not set up correctly on this website yet.')
            ->assertSee('Failed')
            ->assertDontSee($record->photo_path);
        Http::assertNothingSent();
    }

    public function test_the_answer_language_comes_from_the_farmers_own_language_setting(): void
    {
        $farmer = $this->farmer();
        $farmer->update(['locale' => 'bn']);

        $this->actingAs($farmer)->post(route('guidance.crop-health.store'), $this->form(['locale' => 'en']))->assertRedirect();

        $this->assertSame('bn', CropHealthRecord::sole()->locale, 'a "locale" form field is ignored');
    }

    public function test_owner_status_photo_path_and_result_cannot_be_set_from_the_form(): void
    {
        $farmer = $this->farmer();
        $victim = $this->farmer();

        $this->actingAs($farmer)->post(route('guidance.crop-health.store'), $this->form([
            'farmer_id' => $victim->id, 'status' => 'completed', 'attempt_count' => 3, 'guidance' => ['fake' => 'result'],
            'photo_path' => 'crop-health-photos/someone-else.jpg', 'ai_model' => 'fake-model', 'error_code' => 'none',
        ]))->assertRedirect();

        $record = CropHealthRecord::sole();
        $this->assertSame([$farmer->id, CropHealthRecord::STATUS_FAILED, 1, null, null, AiGuidanceException::NOT_CONFIGURED],
            [$record->farmer_id, $record->status, $record->attempt_count, $record->guidance, $record->ai_model, $record->error_code]);
        $this->assertNotSame('crop-health-photos/someone-else.jpg', $record->photo_path);
    }

    public function test_required_fields_are_checked_and_typed_answers_are_kept(): void
    {
        $farmer = $this->farmer();

        $this->actingAs($farmer)->from(route('guidance.crop-health.create'))
            ->post(route('guidance.crop-health.store'), ['submission_token' => (string) Str::uuid(), 'crop_name' => 'Tomato'])
            ->assertRedirect(route('guidance.crop-health.create'));

        // The form comes back with the typed text and a message beside each empty field.
        $this->actingAs($farmer)->get(route('guidance.crop-health.create'))
            ->assertSee('value="Tomato"', false)
            ->assertSee('id="field-crop_stage-error"', false)
            ->assertSee('id="field-affected_part-error"', false)
            ->assertSee('id="field-spread-error"', false)
            ->assertSee('id="field-description-error"', false)
            ->assertDontSee('id="field-crop_name-error"', false)
            ->assertSee('Add one photo of the sick crop.')
            ->assertSee('Please choose the photo again.');

        $this->assertSame(0, CropHealthRecord::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidInputs(): array
    {
        return [
            'crop name too long' => [['crop_name' => str_repeat('a', 101)], 'crop_name'],
            'crop name is a list' => [['crop_name' => ['rice']], 'crop_name'],
            'unknown crop stage' => [['crop_stage' => 'ripe'], 'crop_stage'],
            'stage label instead of code' => [['crop_stage' => 'Flowering'], 'crop_stage'],
            'unknown affected part' => [['affected_part' => 'flower'], 'affected_part'],
            'unknown spread' => [['spread' => 'everywhere'], 'spread'],
            'description too short' => [['description' => 'Spots.'], 'description'],
            'description too long' => [['description' => str_repeat('a', 2001)], 'description'],
            'missing form token' => [['submission_token' => ''], 'submission_token'],
            'form token is not a uuid' => [['submission_token' => 'abc123'], 'submission_token'],
            'form token is a list' => [['submission_token' => [(string) Str::uuid()]], 'submission_token'],
            'crop stage is a list' => [['crop_stage' => ['seedling']], 'crop_stage'],
            'affected part is a list' => [['affected_part' => ['leaf']], 'affected_part'],
            'spread is a list' => [['spread' => ['patches']], 'spread'],
            'description is a list' => [['description' => ['Brown spots on the leaves.']], 'description'],
        ];
    }

    public function test_a_valid_token_is_kept_after_an_error_but_a_malformed_one_is_replaced(): void
    {
        $farmer = $this->farmer();
        $token = (string) Str::uuid();

        $this->actingAs($farmer)->from(route('guidance.crop-health.create'))
            ->post(route('guidance.crop-health.store'), $this->form(['submission_token' => $token, 'crop_stage' => 'bad']));
        $this->actingAs($farmer)->get(route('guidance.crop-health.create'))->assertSee('value="'.$token.'"', false);

        $this->actingAs($farmer)->from(route('guidance.crop-health.create'))
            ->post(route('guidance.crop-health.store'), $this->form(['submission_token' => 'tampered-token']));
        $page = $this->actingAs($farmer)->get(route('guidance.crop-health.create'))->assertDontSee('tampered-token')->getContent();

        preg_match('/name="submission_token" value="([^"]+)"/', $page, $match);
        $this->assertTrue(Str::isUuid($match[1] ?? ''), 'a fresh, valid token is offered so the form can be sent again');
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_values_are_rejected(array $overrides, string $field): void
    {
        $this->actingAs($this->farmer())->post(route('guidance.crop-health.store'), $this->form($overrides))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, CropHealthRecord::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @return array<string, array{0: callable}> */
    public static function badPhotos(): array
    {
        return [
            'no photo' => [fn () => null],
            'svg with a script' => [fn () => UploadedFile::fake()->createWithContent('crop.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
            'php code named .jpg' => [fn () => UploadedFile::fake()->createWithContent('crop.jpg', '<?php echo "run me"; ?>')],
            'gif image' => [fn () => UploadedFile::fake()->image('crop.gif', 100, 100)],
            'pdf document' => [fn () => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf')],
            'larger than 5 MB' => [fn () => UploadedFile::fake()->image('crop.jpg', 100, 100)->size(5121)],
            'wider than 6000 pixels' => [fn () => UploadedFile::fake()->image('crop.png', 6001, 10)],
            'two photos' => [fn () => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]],
        ];
    }

    #[DataProvider('badPhotos')]
    public function test_missing_unsupported_and_oversized_photos_are_rejected(callable $photo): void
    {
        $this->actingAs($this->farmer())->post(route('guidance.crop-health.store'), $this->form(['photo' => $photo()]))
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, CropHealthRecord::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_sending_the_same_form_twice_keeps_the_first_check_unchanged(): void
    {
        $farmer = $this->farmer();
        $form = $this->form();

        $this->actingAs($farmer)->post(route('guidance.crop-health.store'), $form)->assertRedirect();
        $record = CropHealthRecord::sole();

        // Same token again (double click or reload), even with different answers and another photo.
        $this->actingAs($farmer)->post(route('guidance.crop-health.store'), array_merge($form, [
            'crop_name' => 'Changed crop', 'description' => 'Changed description text.', 'photo' => UploadedFile::fake()->image('other.png', 300, 300),
        ]))->assertRedirect(route('guidance.crop-health.show', $record));

        $this->assertSame(1, CropHealthRecord::count());
        $fresh = $record->fresh();
        $this->assertSame(['Boro rice', 'Brown spots with yellow edges on the lower leaves.', $record->photo_path],
            [$fresh->crop_name, $fresh->description, $fresh->photo_path]);
        $this->assertSame([$record->photo_path], Storage::disk('local')->allFiles(), 'the second photo was never stored');
    }

    public function test_two_farmers_may_use_the_same_token_independently(): void
    {
        $token = (string) Str::uuid();

        $this->actingAs($this->farmer())->post(route('guidance.crop-health.store'), $this->form(['submission_token' => $token]))->assertRedirect();
        $this->actingAs($this->farmer())->post(route('guidance.crop-health.store'), $this->form(['submission_token' => $token]))->assertRedirect();

        $this->assertSame(2, CropHealthRecord::where('submission_token', $token)->count());
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_the_loser_of_two_simultaneous_submissions_returns_the_winner_and_deletes_only_its_own_photo(): void
    {
        $farmer = $this->farmer();
        $token = (string) Str::uuid();
        Storage::disk('local')->put('crop-health-photos/winner-display.jpg', 'winner photo');

        // Simulate the race: the other request's row lands after our "already sent?" check, just before our insert.
        CropHealthRecord::creating(function () use ($farmer, $token) {
            DB::table('crop_health_records')->insertOrIgnore([
                'farmer_id' => $farmer->id, 'submission_token' => $token, 'crop_name' => 'Winner crop', 'crop_stage' => 'seedling',
                'affected_part' => 'leaf', 'spread' => 'few_plants', 'description' => 'Saved by the other request.',
                'photo_path' => 'crop-health-photos/winner-display.jpg', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        [$record, $created] = app(CropHealthService::class)->createRecord(
            $farmer, $this->fields(), $token, UploadedFile::fake()->image('loser.jpg', 400, 300), 'en',
        );

        $this->assertFalse($created);
        $this->assertSame(['Winner crop', 'crop-health-photos/winner-display.jpg'], [$record->crop_name, $record->photo_path]);
        $this->assertSame(1, CropHealthRecord::count());
        $this->assertSame(['crop-health-photos/winner-display.jpg'], Storage::disk('local')->allFiles(), 'only the loser\'s new photo is deleted');
    }

    public function test_a_failed_save_deletes_the_photo_it_stored_and_reports_the_error(): void
    {
        $farmer = $this->farmer();
        CropHealthRecord::creating(fn () => throw new RuntimeException('database went away'));

        try {
            app(CropHealthService::class)->createRecord($farmer, $this->fields(), (string) Str::uuid(), UploadedFile::fake()->image('crop.jpg', 400, 300), 'en');
            $this->fail('the error must not be swallowed');
        } catch (RuntimeException $e) {
            $this->assertSame('database went away', $e->getMessage());
        }

        $this->assertSame(0, CropHealthRecord::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_creating_checks_is_rate_limited_per_account(): void
    {
        $farmer = $this->farmer();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($farmer)->post(route('guidance.crop-health.store'), $this->form())->assertRedirect();
        }
        $this->actingAs($farmer)->post(route('guidance.crop-health.store'), $this->form())->assertTooManyRequests();
        $this->assertSame(5, CropHealthRecord::count());

        // The limit is per account: another farmer is not blocked.
        $this->actingAs($this->farmer())->post(route('guidance.crop-health.store'), $this->form())->assertRedirect();
    }

    /** @return array<string, string> the farmer's answers only, for calling the service directly */
    private function fields(): array
    {
        return array_intersect_key($this->form(), array_flip(['crop_name', 'crop_stage', 'affected_part', 'spread', 'description']));
    }
}
