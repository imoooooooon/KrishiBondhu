<?php

namespace Tests\Feature\CropHealth;

use App\Exceptions\AiGuidanceException;
use App\Models\CropHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** F16 T5: the result page, trying a failed check again, and the private photo. The AI service is always faked. */
class CropHealthResultTest extends TestCase
{
    use RefreshDatabase;

    private const AI_URL = 'generativelanguage.googleapis.com/*';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['services.gemini.api_key' => 'test-key-never-real', 'services.gemini.model' => 'gemini-test-model']);
        $this->freezeSecond(); // the database keeps whole seconds only, so cooldown checks must not cross a second
    }

    private function show(CropHealthRecord $record)
    {
        return $this->actingAs($record->farmer)->get(route('guidance.crop-health.show', $record))->assertOk();
    }

    public function test_a_ready_result_shows_every_section_and_the_fixed_notice(): void
    {
        $record = CropHealthRecord::factory()->completed()->create();

        $this->show($record)
            ->assertSee('not a confirmed diagnosis')
            ->assertSeeInOrder([
                'What can be seen', 'Brown spots with yellow edges on lower leaves.',
                'Possible problems', 'None of them is confirmed.', 'Early blight', 'Disease',
                'Signs that fit', 'Brown spots with rings fit this disease.',
                'How to check', 'Look for rings inside the spots on the oldest leaves.',
                'What you can do now', 'Remove badly affected lower leaves.',
                'How to prevent it next time', 'Do not water the leaves in the evening.',
                'When to contact an agriculture officer', 'Spots spread to most plants within a few days.',
                'What this guidance cannot tell you', 'This is not a confirmed diagnosis.',
            ])
            ->assertDontSee('Try again')
            ->assertDontSee('photo_quality'); // structured sections, never raw JSON
    }

    public function test_ai_text_is_escaped_and_never_runs_as_html(): void
    {
        $record = CropHealthRecord::factory()->completed([
            'care_steps' => ['<script>alert("care")</script>'],
            'possible_problems' => [['name' => '<img src=x onerror=alert(1)>', 'kind' => 'pest', 'matching_signs' => '<b>bold</b>', 'how_to_check' => 'Look closely.']],
        ])->create();

        $this->show($record)
            ->assertDontSee('<script>alert("care")</script>', false)
            ->assertDontSee('<img src=x onerror', false)
            ->assertDontSee('<b>bold</b>', false)
            ->assertSee('&lt;script&gt;', false);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function photosThatCannotBeJudged(): array
    {
        return [
            'unclear' => ['unclear', 'The photo was not clear enough to judge.'],
            'not a crop' => ['not_a_crop', 'The photo does not seem to show a crop.'],
        ];
    }

    #[DataProvider('photosThatCannotBeJudged')]
    public function test_a_photo_that_cannot_be_judged_shows_only_our_fixed_advice_and_no_ai_text(string $quality, string $message): void
    {
        // Even if the saved answer has problems, symptoms and care text, none of the AI's words are shown for it.
        $record = CropHealthRecord::factory()->completed(['photo_quality' => $quality])->create();

        $this->show($record)
            ->assertSee('No possible problems could be named')
            ->assertSee($message)
            ->assertSee('Take a new photo in daylight, close to the sick part')
            ->assertSee('contact your local Upazila Agriculture Office')
            ->assertSee('not a confirmed diagnosis') // our fixed notice stays
            ->assertDontSee('Possible problems')
            ->assertDontSee('Early blight')
            ->assertDontSee('Brown spots with yellow edges on lower leaves.') // AI symptoms
            ->assertDontSee('Remove badly affected lower leaves.')           // AI care step
            ->assertDontSee('Do not water the leaves in the evening.')       // AI prevention
            ->assertDontSee('Spots spread to most plants within a few days.'); // AI referral text
    }

    public function test_a_damaged_saved_result_still_renders_safely(): void
    {
        $record = CropHealthRecord::factory()->completed()->create();
        $record->forceFill(['guidance' => ['photo_quality' => 'clear', 'care_steps' => 'not a list', 'possible_problems' => [['name' => 'Half a problem']], 'limitations' => [['nested']]]])->save();

        $this->show($record)->assertSee('not a confirmed diagnosis')->assertDontSee('Half a problem')->assertDontSee('not a list');
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function failures(): array
    {
        return [
            'not configured' => [AiGuidanceException::NOT_CONFIGURED, 'The AI guidance service is not set up correctly on this website yet.'],
            'rate limited' => [AiGuidanceException::RATE_LIMITED, 'The AI service is very busy right now.'],
            'unusable answer' => [AiGuidanceException::INVALID_RESPONSE, 'The AI service gave an answer we could not use.'],
            'photo missing' => [AiGuidanceException::PHOTO_MISSING, 'The saved photo could not be read.'],
            'timeout' => [AiGuidanceException::TIMEOUT, 'We could not generate guidance right now.'],
        ];
    }

    #[DataProvider('failures')]
    public function test_a_failure_shows_a_simple_message_and_try_again(string $code, string $message): void
    {
        $record = CropHealthRecord::factory()->failed($code)->create();

        $this->show($record)
            ->assertSee('Guidance could not be generated')
            ->assertSee($message)
            ->assertSee('Try again')
            ->assertSee('2 tries left for this request.')
            ->assertSee(route('guidance.crop-health.retry', $record))
            ->assertDontSee($code)
            ->assertDontSee('What you can do now');
    }

    public function test_no_try_again_button_once_the_attempts_are_used_up(): void
    {
        $record = CropHealthRecord::factory()->failed(attempts: CropHealthRecord::MAX_ATTEMPTS)->create();

        $this->show($record)->assertDontSee('Try again')->assertSee('No more tries are left for this request.');
    }

    public function test_a_check_in_progress_asks_the_farmer_to_wait_and_reloads(): void
    {
        $record = CropHealthRecord::factory()->processing()->create();

        $this->show($record)->assertSee('Preparing your guidance')->assertSee('<meta http-equiv="refresh" content="5">', false)->assertDontSee('Try again');
    }

    public function test_try_again_uses_the_same_saved_input_and_can_complete_the_check(): void
    {
        $record = CropHealthRecord::factory()->withPhoto()->failed(AiGuidanceException::TIMEOUT)->create(['crop_name' => 'Potato']);
        $answer = CropHealthRecord::factory()->completed()->make()->guidance;
        Http::fake([self::AI_URL => Http::response(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => json_encode($answer)]]]]])]);

        // Even if a form tried to change the input, a retry sends only what was saved.
        $this->actingAs($record->farmer)->post(route('guidance.crop-health.retry', $record), ['crop_name' => 'Changed crop'])
            ->assertRedirect(route('guidance.crop-health.show', $record))
            ->assertSessionHasNoErrors();

        $fresh = $record->fresh();
        $this->assertSame([CropHealthRecord::STATUS_COMPLETED, 2, null, 'Potato'], [$fresh->status, $fresh->attempt_count, $fresh->error_code, $fresh->crop_name]);
        Http::assertSent(fn (Request $request) => str_contains($request['input'][0]['text'], '"crop": "Potato"')
            && ! str_contains($request->body(), 'Changed crop'));
        $this->show($fresh)->assertSee('Early blight')->assertDontSee('Try again');
    }

    /** @return array<string, array{0: callable}> */
    public static function retriesThatAreRefused(): array
    {
        return [
            'already completed' => [fn () => CropHealthRecord::factory()->completed()->create()],
            'running now' => [fn () => CropHealthRecord::factory()->processing()->create()],
            'out of attempts' => [fn () => CropHealthRecord::factory()->failed(attempts: CropHealthRecord::MAX_ATTEMPTS)->create()],
            'inside the cooldown' => [fn () => CropHealthRecord::factory()->failed()->create(['last_attempt_at' => now()])],
        ];
    }

    #[DataProvider('retriesThatAreRefused')]
    public function test_a_retry_that_is_not_allowed_is_refused_with_a_message_and_no_ai_call(callable $make): void
    {
        $record = $make();
        $before = $record->fresh()->only(['status', 'attempt_count', 'guidance', 'error_code']);

        $this->actingAs($record->farmer)->post(route('guidance.crop-health.retry', $record))
            ->assertRedirect(route('guidance.crop-health.show', $record))
            ->assertSessionHasErrors('retry');

        $this->assertSame($before, $record->fresh()->only(['status', 'attempt_count', 'guidance', 'error_code']));
        Http::assertNothingSent();
    }

    public function test_the_cooldown_message_says_how_long_to_wait(): void
    {
        $record = CropHealthRecord::factory()->failed()->create(['last_attempt_at' => now()]);

        $this->actingAs($record->farmer)->from(route('guidance.crop-health.show', $record))
            ->post(route('guidance.crop-health.retry', $record));

        $this->show($record)->assertSee('Please wait 30 seconds before trying again.');
    }

    public function test_the_owner_gets_the_private_photo_with_safe_headers(): void
    {
        $record = CropHealthRecord::factory()->withPhoto()->completed()->create();

        $response = $this->actingAs($record->farmer)->get(route('guidance.crop-health.photo', $record));

        $response->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(Storage::disk('local')->get($record->photo_path), $response->getContent());
        $this->assertFileDoesNotExist(public_path($record->photo_path));
    }

    public function test_a_missing_photo_file_answers_not_found(): void
    {
        $record = CropHealthRecord::factory()->completed()->create(); // no file written

        $this->actingAs($record->farmer)->get(route('guidance.crop-health.photo', $record))->assertNotFound();
    }

    public function test_retrying_is_rate_limited_per_account(): void
    {
        $farmer = User::factory()->withRoles(Role::FARMER)->create();
        $record = CropHealthRecord::factory()->for($farmer, 'farmer')->completed()->create();

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($farmer)->post(route('guidance.crop-health.retry', $record))->assertRedirect();
        }
        $this->actingAs($farmer)->post(route('guidance.crop-health.retry', $record))->assertTooManyRequests();
    }
}
