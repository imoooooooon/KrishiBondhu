<?php

namespace Tests\Feature\AnimalHealth;

use App\Http\Requests\AnimalHealth\StoreAnimalHealthRequest;
use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\AnimalHealthService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * F17 T3: validating an animal check and saving it with its optional private photo, once per form.
 *
 * The real store route stays switched off until the reviewed urgency rules exist (T4), so the validation tests send
 * the form to a test-only route that uses the real StoreAnimalHealthRequest. The saving tests call the service directly
 * with an explicit TEST urgency. No AI request is possible here.
 */
class AnimalHealthSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private const VALIDATE_URL = '/_test/f17-validate';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        Route::post(self::VALIDATE_URL, fn (StoreAnimalHealthRequest $request) => response()->json($request->assessmentFields()))
            ->middleware(['web', 'auth']);
    }

    private function farmer(): User
    {
        return User::factory()->withRoles(Role::FARMER)->create();
    }

    /** @return array<string, mixed> a complete, valid form (no symptom ticked: the approved checklist is still empty) */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'submission_token' => (string) Str::uuid(),
            'species' => 'goat',
            'animal_label' => 'Lali',
            'age_group' => 'young',
            'symptom_duration' => '1_3_days',
            'eating' => 'less',
            'drinking' => 'not_sure',
            'description' => 'Loose dung since yesterday and lying down more than usual.',
        ], $overrides);
    }

    /** @return array<string, mixed> the farmer's answers as the service receives them */
    private function fields(array $overrides = []): array
    {
        return array_merge(['species' => 'cow', 'animal_label' => null, 'age_group' => 'adult', 'symptoms' => [],
            'symptom_duration' => 'today', 'eating' => 'normal', 'drinking' => 'less', 'description' => 'Standing apart and not chewing the cud.'], $overrides);
    }

    private function create(User $farmer, ?UploadedFile $photo = null, array $overrides = [], ?string $token = null): array
    {
        return app(AnimalHealthService::class)->createRecord(
            $farmer, $this->fields($overrides), $token ?? (string) Str::uuid(), $photo, 'en', AnimalHealthRecord::URGENCY_VET_NEEDED, ['test_reason'],
        );
    }

    // ---- validation (StoreAnimalHealthRequest) ----

    public function test_a_valid_form_passes_and_only_the_farmers_answers_are_kept(): void
    {
        $this->actingAs($this->farmer())->postJson(self::VALIDATE_URL, $this->form([
            'farmer_id' => 999, 'urgency' => 'monitor', 'urgency_reasons' => ['x'], 'status' => 'completed',
            'guidance' => ['x'], 'photo_path' => 'x.jpg', 'locale' => 'bn',
        ]))->assertOk()->assertExactJson([
            'species' => 'goat', 'animal_label' => 'Lali', 'age_group' => 'young', 'symptoms' => [],
            'symptom_duration' => '1_3_days', 'eating' => 'less', 'drinking' => 'not_sure',
            'description' => 'Loose dung since yesterday and lying down more than usual.',
        ]);
    }

    public function test_the_name_and_the_photo_are_optional_and_no_ticked_symptom_means_an_empty_list(): void
    {
        $data = $this->form();
        unset($data['animal_label']);

        $this->actingAs($this->farmer())->postJson(self::VALIDATE_URL, $data)
            ->assertOk()->assertJsonPath('animal_label', null)->assertJsonPath('symptoms', []);
    }

    /** @return array<string, array{0: string}> */
    public static function acceptedPhotoTypes(): array
    {
        return ['jpeg' => ['cow.jpg'], 'png' => ['cow.png']];
    }

    #[DataProvider('acceptedPhotoTypes')]
    public function test_a_valid_jpeg_or_png_photo_is_accepted_and_stored(string $name): void
    {
        $this->actingAs($this->farmer())->postJson(self::VALIDATE_URL, $this->form(['photo' => UploadedFile::fake()->image($name, 800, 600)]))->assertOk();

        [$record] = $this->create($this->farmer(), UploadedFile::fake()->image($name, 800, 600));
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring(Storage::disk('local')->get($record->photo_path))[2], 'always saved as JPEG');
    }

    public function test_the_description_and_name_are_trimmed_and_an_empty_name_becomes_null(): void
    {
        $this->actingAs($this->farmer())->postJson(self::VALIDATE_URL, $this->form(['description' => "   Loose dung since yesterday.  \n ", 'animal_label' => '   ']))
            ->assertOk()
            ->assertJsonPath('description', 'Loose dung since yesterday.')
            ->assertJsonPath('animal_label', null);
    }

    public function test_after_an_error_the_answers_and_a_valid_token_are_kept_but_a_malformed_token_is_replaced(): void
    {
        $farmer = $this->farmer();
        $token = (string) Str::uuid();

        $this->actingAs($farmer)->from(route('guidance.animal-health.create'))
            ->post(self::VALIDATE_URL, $this->form(['submission_token' => $token, 'animal_label' => 'Rani', 'description' => 'Short']))
            ->assertRedirect(route('guidance.animal-health.create'));
        $this->actingAs($farmer)->get(route('guidance.animal-health.create'))
            ->assertSee('value="'.$token.'"', false)
            ->assertSee('value="Rani"', false)
            ->assertSee('<option value="goat" selected', false)
            ->assertSee('Describe the problem in a little more detail');

        $this->actingAs($farmer)->from(route('guidance.animal-health.create'))
            ->post(self::VALIDATE_URL, $this->form(['submission_token' => 'tampered-token']));
        $page = $this->actingAs($farmer)->get(route('guidance.animal-health.create'))->assertDontSee('tampered-token')->getContent();
        preg_match('/name="submission_token" value="([^"]+)"/', $page, $match);
        $this->assertTrue(Str::isUuid($match[1] ?? ''), 'a fresh, valid token is offered');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidInputs(): array
    {
        return [
            'sheep is not supported' => [['species' => 'sheep'], 'species'],
            'species is a list' => [['species' => ['cow']], 'species'],
            'missing species' => [['species' => ''], 'species'],
            'unknown age group' => [['age_group' => 'old'], 'age_group'],
            'unknown duration' => [['symptom_duration' => '2_weeks'], 'symptom_duration'],
            'label instead of code' => [['symptom_duration' => 'Started today'], 'symptom_duration'],
            'unknown eating answer' => [['eating' => 'some'], 'eating'],
            'eating is a list' => [['eating' => ['normal']], 'eating'],
            'unknown drinking answer' => [['drinking' => 'lots'], 'drinking'],
            'missing drinking answer' => [['drinking' => ''], 'drinking'],
            'name too long' => [['animal_label' => str_repeat('a', 61)], 'animal_label'],
            'name is a list' => [['animal_label' => ['Lali']], 'animal_label'],
            'description too short' => [['description' => 'Sick.'], 'description'],
            'description too long' => [['description' => str_repeat('a', 2001)], 'description'],
            'description is a list' => [['description' => ['Loose dung since yesterday.']], 'description'],
            'missing form token' => [['submission_token' => ''], 'submission_token'],
            'form token is not a uuid' => [['submission_token' => 'abc123'], 'submission_token'],
            'form token is a list' => [['submission_token' => [(string) Str::uuid()]], 'submission_token'],
            'symptoms is text' => [['symptoms' => 'diarrhoea'], 'symptoms'],
            'symptoms is not a list' => [['symptoms' => ['a' => 'x']], 'symptoms'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_values_are_rejected(array $overrides, string $field): void
    {
        $this->actingAs($this->farmer())->postJson(self::VALIDATE_URL, $this->form($overrides))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_ticked_signs_from_the_approved_checklist_are_kept_in_order(): void
    {
        $this->actingAs($this->farmer())->postJson(self::VALIDATE_URL, $this->form(['symptoms' => ['diarrhoea', 'coughing']]))
            ->assertOk()->assertJsonPath('symptoms', ['diarrhoea', 'coughing']);
    }

    /** @return array<string, array{0: mixed, 1: string}> */
    public static function badSymptomLists(): array
    {
        return [
            'unknown code' => [['diarrhoea', 'fever'], 'symptoms.1'],
            'label instead of code' => [['Cannot stand up'], 'symptoms.0'],
            'same sign twice' => [['diarrhoea', 'diarrhoea'], 'symptoms.0'],
            'more signs than the checklist has' => [array_merge(array_keys(AnimalHealthRecord::SYMPTOMS), ['diarrhoea']), 'symptoms'],
        ];
    }

    #[DataProvider('badSymptomLists')]
    public function test_unknown_duplicate_or_too_many_signs_are_rejected(mixed $symptoms, string $field): void
    {
        $this->actingAs($this->farmer())->postJson(self::VALIDATE_URL, $this->form(['symptoms' => $symptoms]))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    /** @return array<string, array{0: callable}> */
    public static function badPhotos(): array
    {
        return [
            'svg with a script' => [fn () => UploadedFile::fake()->createWithContent('cow.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
            'php code named .jpg' => [fn () => UploadedFile::fake()->createWithContent('cow.jpg', '<?php echo "run me"; ?>')],
            'gif image' => [fn () => UploadedFile::fake()->image('cow.gif', 100, 100)],
            'pdf document' => [fn () => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf')],
            'larger than 5 MB' => [fn () => UploadedFile::fake()->image('cow.jpg', 100, 100)->size(5121)],
            'wider than 6000 pixels' => [fn () => UploadedFile::fake()->image('cow.png', 6001, 10)],
            'more than 12 megapixels' => [fn () => UploadedFile::fake()->image('cow.png', 4000, 3001)],
            'two photos' => [fn () => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]],
        ];
    }

    #[DataProvider('badPhotos')]
    public function test_unsupported_and_oversized_photos_are_rejected(callable $photo): void
    {
        $this->actingAs($this->farmer())->postJson(self::VALIDATE_URL, $this->form(['photo' => $photo()]))
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
    }

    public function test_an_account_without_the_farmer_role_cannot_send_the_form(): void
    {
        $this->actingAs(User::factory()->withRoles(Role::VETERINARIAN)->create())->postJson(self::VALIDATE_URL, $this->form())->assertForbidden();
    }

    // ---- the form page ----

    public function test_the_form_has_a_server_made_token_but_still_cannot_be_sent(): void
    {
        $page = $this->actingAs($this->farmer())->get(route('guidance.animal-health.create'))
            ->assertOk()
            ->assertSee('action="'.route('guidance.animal-health.store').'"', false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('<fieldset disabled', false)
            ->assertDontSee('type="submit"', false)
            ->getContent();

        preg_match('/name="submission_token" value="([^"]+)"/', $page, $match);
        $this->assertTrue(Str::isUuid($match[1] ?? ''));
        $this->actingAs($this->farmer())->post(route('guidance.animal-health.store'), $this->form())->assertStatus(501);
        $this->assertSame(0, AnimalHealthRecord::count());
    }

    // ---- saving (AnimalHealthService::createRecord) ----

    public function test_an_assessment_with_a_photo_is_saved_with_the_given_urgency_and_a_private_photo(): void
    {
        $farmer = $this->farmer();

        [$record, $created] = app(AnimalHealthService::class)->createRecord(
            $farmer, $this->fields(['symptoms' => ['test_symptom']]), (string) Str::uuid(), UploadedFile::fake()->image('my cow.jpg', 800, 600),
            'bn', AnimalHealthRecord::URGENCY_EMERGENCY, ['reason_a', 'reason_b'],
        );

        $record = $record->fresh();
        $this->assertTrue($created);
        $this->assertSame([$farmer->id, 'bn', AnimalHealthRecord::STATUS_PENDING, 0], [$record->farmer_id, $record->locale, $record->status, $record->attempt_count]);
        $this->assertSame([AnimalHealthRecord::URGENCY_EMERGENCY, ['reason_a', 'reason_b']], [$record->urgency, $record->urgency_reasons]);
        $this->assertSame(['cow', 'adult', 'today', 'normal', 'less'], [$record->species, $record->age_group, $record->symptom_duration, $record->eating, $record->drinking]);

        // Private disk, own folder, a generated name (not "my cow.jpg"), and only the display image is kept.
        $this->assertMatchesRegularExpression('#^animal-health-photos/[0-9a-f]{32}-display\.jpg$#', $record->photo_path);
        $this->assertSame([$record->photo_path], Storage::disk('local')->allFiles());
        $this->assertFileDoesNotExist(public_path($record->photo_path));
        Http::assertNothingSent();
    }

    public function test_an_assessment_without_a_photo_stores_no_file(): void
    {
        [$record] = $this->create($this->farmer());

        $this->assertNull($record->fresh()->photo_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_any_language_other_than_bangla_is_saved_as_english(): void
    {
        [$record] = app(AnimalHealthService::class)->createRecord($this->farmer(), $this->fields(), (string) Str::uuid(), null, 'fr', AnimalHealthRecord::URGENCY_MONITOR, []);

        $this->assertSame('en', $record->fresh()->locale);
    }

    /** @return array<string, array{0: string}> */
    public static function invalidUrgencies(): array
    {
        return ['empty' => [''], 'unknown' => ['safe'], 'label instead of code' => ['Emergency']];
    }

    #[DataProvider('invalidUrgencies')]
    public function test_nothing_is_saved_or_stored_without_a_valid_urgency(string $urgency): void
    {
        try {
            app(AnimalHealthService::class)->createRecord($this->farmer(), $this->fields(), (string) Str::uuid(), UploadedFile::fake()->image('cow.jpg', 400, 300), 'en', $urgency, []);
            $this->fail('an assessment without a valid urgency must be refused');
        } catch (InvalidArgumentException) {
        }

        $this->assertSame(0, AnimalHealthRecord::count());
        $this->assertSame([], Storage::disk('local')->allFiles(), 'refused before the photo is stored');
    }

    public function test_an_unusable_photo_becomes_a_photo_error_and_nothing_is_saved(): void
    {
        $this->expectException(ValidationException::class);

        try {
            $this->create($this->farmer(), UploadedFile::fake()->createWithContent('cow.jpg', 'not really a jpeg'));
        } finally {
            $this->assertSame(0, AnimalHealthRecord::count());
            $this->assertSame([], Storage::disk('local')->allFiles());
        }
    }

    public function test_a_cut_off_jpeg_is_rejected_as_a_photo_error(): void
    {
        $bytes = UploadedFile::fake()->image('cow.jpg', 600, 400)->getContent();
        $this->expectException(ValidationException::class);

        try {
            $this->create($this->farmer(), UploadedFile::fake()->createWithContent('cow.jpg', substr($bytes, 0, intdiv(strlen($bytes), 2))));
        } finally {
            $this->assertSame([0, []], [AnimalHealthRecord::count(), Storage::disk('local')->allFiles()]);
        }
    }

    public function test_a_large_photo_is_stored_at_most_1600_pixels_without_its_metadata(): void
    {
        // A JPEG with an EXIF block carrying a fake GPS note, inserted right after the start-of-image marker.
        $jpeg = UploadedFile::fake()->image('cow.jpg', 3000, 2000)->getContent();
        $exif = "Exif\0\0GPS-SECRET-23.81N-90.41E";
        $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $this->assertStringContainsString('GPS-SECRET', $withExif);

        [$record] = $this->create($this->farmer(), UploadedFile::fake()->createWithContent('my farm cow.jpg', $withExif));

        $stored = Storage::disk('local')->get($record->photo_path);
        [$width, $height] = getimagesizefromstring($stored);
        $this->assertSame([1600, 1067], [$width, $height]);
        $this->assertStringNotContainsString('GPS-SECRET', $stored);
        $this->assertStringNotContainsString('my farm cow', $record->photo_path);
    }

    public function test_a_different_unique_rule_failing_is_reported_not_treated_as_a_duplicate(): void
    {
        $farmer = $this->farmer();
        $token = (string) Str::uuid();

        // Even with a same-token row present, an error on ANOTHER unique index must not be hidden as "duplicate".
        AnimalHealthRecord::creating(function () use ($farmer, $token) {
            DB::table('animal_health_records')->insertOrIgnore([
                'farmer_id' => $farmer->id, 'submission_token' => $token, 'species' => 'cow', 'age_group' => 'adult',
                'symptoms' => '[]', 'symptom_duration' => 'today', 'eating' => 'normal', 'drinking' => 'normal',
                'description' => 'Row from another request.', 'urgency' => AnimalHealthRecord::URGENCY_MONITOR,
                'urgency_reasons' => '[]', 'created_at' => now(), 'updated_at' => now(),
            ]);
            throw new UniqueConstraintViolationException('mysql', 'insert into animal_health_records ...', [],
                new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'animal_health_records.some_other_unique'"));
        });

        try {
            $this->create($farmer, UploadedFile::fake()->image('cow.jpg', 400, 300), token: $token);
            $this->fail('a different unique error must be reported');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertStringContainsString('some_other_unique', $e->getMessage());
        }

        $this->assertSame([], Storage::disk('local')->allFiles(), 'the new photo is still cleaned up');
    }

    public function test_sending_the_same_form_twice_keeps_the_first_assessment_unchanged(): void
    {
        $farmer = $this->farmer();
        $token = (string) Str::uuid();
        [$first] = $this->create($farmer, UploadedFile::fake()->image('a.jpg', 400, 300), token: $token);

        // Same token again (double click or reload), even with different answers and another photo.
        [$second, $created] = app(AnimalHealthService::class)->createRecord(
            $farmer, $this->fields(['description' => 'Changed description text.', 'species' => 'goat']), $token,
            UploadedFile::fake()->image('b.png', 300, 300), 'en', AnimalHealthRecord::URGENCY_MONITOR, [],
        );

        $this->assertFalse($created);
        $this->assertTrue($second->is($first));
        $fresh = $first->fresh();
        $this->assertSame(['cow', 'Standing apart and not chewing the cud.', AnimalHealthRecord::URGENCY_VET_NEEDED, $first->photo_path],
            [$fresh->species, $fresh->description, $fresh->urgency, $fresh->photo_path]);
        $this->assertSame(1, AnimalHealthRecord::count());
        $this->assertSame([$first->photo_path], Storage::disk('local')->allFiles(), 'the second photo was never stored');
    }

    public function test_two_farmers_may_use_the_same_token_independently(): void
    {
        $token = (string) Str::uuid();

        $this->create($this->farmer(), token: $token);
        $this->create($this->farmer(), token: $token);

        $this->assertSame(2, AnimalHealthRecord::where('submission_token', $token)->count());
    }

    public function test_the_loser_of_two_simultaneous_submissions_returns_the_winner_and_deletes_only_its_own_photo(): void
    {
        $farmer = $this->farmer();
        $token = (string) Str::uuid();
        Storage::disk('local')->put('animal-health-photos/winner-display.jpg', 'winner photo');

        // Simulated race: the other request's row lands after our "already sent?" check, just before our insert.
        AnimalHealthRecord::creating(function () use ($farmer, $token) {
            DB::table('animal_health_records')->insertOrIgnore([
                'farmer_id' => $farmer->id, 'submission_token' => $token, 'species' => 'goat', 'age_group' => 'adult',
                'symptoms' => '[]', 'symptom_duration' => 'today', 'eating' => 'normal', 'drinking' => 'normal',
                'description' => 'Saved by the other request.', 'photo_path' => 'animal-health-photos/winner-display.jpg',
                'urgency' => AnimalHealthRecord::URGENCY_MONITOR, 'urgency_reasons' => '[]', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        [$record, $created] = $this->create($farmer, UploadedFile::fake()->image('loser.jpg', 400, 300), token: $token);

        $this->assertFalse($created);
        $this->assertSame(['Saved by the other request.', 'animal-health-photos/winner-display.jpg'], [$record->description, $record->photo_path]);
        $this->assertSame(1, AnimalHealthRecord::count());
        $this->assertSame(['animal-health-photos/winner-display.jpg'], Storage::disk('local')->allFiles(), 'only the loser\'s new photo is deleted');
    }

    public function test_a_failed_save_deletes_the_photo_it_stored_and_reports_the_error(): void
    {
        AnimalHealthRecord::creating(fn () => throw new RuntimeException('database went away'));

        try {
            $this->create($this->farmer(), UploadedFile::fake()->image('cow.jpg', 400, 300));
            $this->fail('the error must not be swallowed');
        } catch (RuntimeException $e) {
            $this->assertSame('database went away', $e->getMessage());
        }

        $this->assertSame(0, AnimalHealthRecord::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
