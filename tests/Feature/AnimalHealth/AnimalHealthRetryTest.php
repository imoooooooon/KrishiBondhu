<?php

namespace Tests\Feature\AnimalHealth;

use App\Exceptions\AiGuidanceException;
use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\AnimalHealthService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * F17 T5: trying a failed check again. Every limit is enforced by the record and its single UPDATE claim; the route only
 * asks. The AI service is ALWAYS faked. Concurrency is SIMULATED inside one process (a second call made while the first
 * is waiting for the fake AI answer), not done with two real simultaneous database connections.
 */
class AnimalHealthRetryTest extends TestCase
{
    use RefreshDatabase;

    private const AI_URL = 'generativelanguage.googleapis.com/*';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['services.gemini.api_key' => 'test-key-never-real', 'services.gemini.model' => 'gemini-test-model']);
        $this->freezeSecond(); // the database keeps whole seconds only, so cooldown and stale boundaries must not cross a second
    }

    /** @return array<string, mixed> */
    private function answer(array $overrides = []): array
    {
        return array_merge([
            'photo_assessment' => 'no_photo', 'summary' => 'Your adult cow has loose dung and is eating less since yesterday.',
            'possible_causes' => [['name' => 'Digestive upset', 'matching_signs' => 'Loose dung fits this.']],
            'safe_care' => ['Keep clean drinking water within reach.'], 'warning_signs' => ['The cow cannot stand.'],
            'limitations' => ['This is not a diagnosis.'], 'urgent_vet_advised' => false,
        ], $overrides);
    }

    private function aiResponds(?array $answer = null)
    {
        return Http::response(['status' => 'completed', 'model' => 'gemini-test-model', 'steps' => [['type' => 'model_output',
            'content' => [['type' => 'text', 'text' => json_encode($answer ?? $this->answer())]]]]]);
    }

    private function retry(AnimalHealthRecord $record)
    {
        return $this->actingAs($record->farmer)->post(route('guidance.animal-health.retry', $record));
    }

    // ---- who may retry ----

    public function test_guests_other_farmers_and_non_farmers_cannot_retry_and_nothing_changes(): void
    {
        $record = AnimalHealthRecord::factory()->failed()->create();
        $before = $record->fresh()->only(['status', 'attempt_count', 'error_code']);

        $this->post(route('guidance.animal-health.retry', $record))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->withRoles(Role::VETERINARIAN)->create())->post(route('guidance.animal-health.retry', $record))->assertForbidden();
        $this->actingAs(User::factory()->withRoles(Role::FARMER)->create())->post(route('guidance.animal-health.retry', $record))->assertNotFound();

        $this->assertSame($before, $record->fresh()->only(['status', 'attempt_count', 'error_code']));
        Http::assertNothingSent();
    }

    public function test_retry_is_a_post_only_route_behind_the_web_group_with_csrf_protection_login_and_a_rate_limit(): void
    {
        $route = Route::getRoutes()->getByName('guidance.animal-health.retry');

        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('web', $route->gatherMiddleware());
        $this->assertContains('auth', $route->gatherMiddleware());
        $this->assertContains('throttle:6,1,animal-health-retry', $route->gatherMiddleware());

        // The "web" group is registered once the app has handled a request; it is where the CSRF check lives.
        $farmer = AnimalHealthRecord::factory()->failed()->create()->farmer;
        $this->actingAs($farmer)->get(route('guidance.animal-health.index'))->assertOk();
        $this->assertContains(PreventRequestForgery::class, app('router')->getMiddlewareGroups()['web'], 'the CSRF check is part of the group this route uses');
        $this->actingAs($farmer)->get('/guidance/animal-health/1/retry')->assertStatus(405);
    }

    public function test_the_page_form_posts_to_retry_with_a_csrf_token(): void
    {
        $record = AnimalHealthRecord::factory()->failed()->create();

        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('method="POST" action="'.route('guidance.animal-health.retry', $record).'"', false)
            ->assertSee('name="_token"', false);
    }

    public function test_retrying_is_rate_limited_per_account(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->create();

        for ($i = 0; $i < 6; $i++) {
            $this->retry($record)->assertRedirect();
        }
        $this->retry($record)->assertTooManyRequests();
    }

    // ---- a retry that is allowed ----

    public function test_a_failed_check_is_retried_with_the_same_saved_answers_and_can_complete(): void
    {
        Http::fake([self::AI_URL => $this->aiResponds($this->answer(['photo_assessment' => 'relevant']))]); // a photo is sent, so the answer must say what it thinks of it
        $record = AnimalHealthRecord::factory()->withPhoto()->failed(AiGuidanceException::TIMEOUT)->create([
            'species' => 'goat', 'animal_label' => 'Rani', 'symptoms' => ['diarrhoea'], 'description' => 'Loose dung since yesterday.',
            'urgency' => AnimalHealthRecord::URGENCY_VET_NEEDED, 'urgency_reasons' => ['vet_assessment_needed'],
        ]);
        $inputBefore = $record->fresh()->only(['species', 'animal_label', 'age_group', 'symptoms', 'symptom_duration', 'eating', 'drinking', 'description', 'photo_path', 'urgency', 'urgency_reasons', 'farmer_id']);
        $photo = Storage::disk('local')->get($record->photo_path);

        // Even if a form tried to change the answers, a retry sends only what was saved.
        $this->actingAs($record->farmer)->post(route('guidance.animal-health.retry', $record), ['description' => 'Changed words', 'urgency' => 'monitor', 'symptoms' => ['cannot_stand']])
            ->assertRedirect(route('guidance.animal-health.show', $record))->assertSessionHasNoErrors();

        $fresh = $record->fresh();
        $this->assertSame([AnimalHealthRecord::STATUS_COMPLETED, 2, null], [$fresh->status, $fresh->attempt_count, $fresh->error_code]);
        $this->assertSame($inputBefore, $fresh->only(array_keys($inputBefore)), 'answers, photo and urgency are untouched');
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_contains($request['input'][0]['text'], 'Loose dung since yesterday.')
            && ! str_contains($request->body(), 'Changed words') && ! str_contains($request->body(), 'Rani')
            && base64_decode($request['input'][1]['data'], true) === $photo);
    }

    public function test_a_retry_that_fails_again_shows_a_safe_message_and_uses_one_more_attempt(): void
    {
        Http::fake([self::AI_URL => Http::response(['error' => ['status' => 'X', 'message' => 'SECRET-PROVIDER-DETAIL']], 429)]);
        $record = AnimalHealthRecord::factory()->failed()->create();

        $this->retry($record)->assertRedirect();

        $fresh = $record->fresh();
        $this->assertSame([AnimalHealthRecord::STATUS_FAILED, AiGuidanceException::RATE_LIMITED, 2], [$fresh->status, $fresh->error_code, $fresh->attempt_count]);
        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('The AI service is very busy right now.')
            ->assertDontSee('SECRET-PROVIDER-DETAIL')
            ->assertDontSee(AiGuidanceException::RATE_LIMITED);
    }

    public function test_the_cooldown_ends_exactly_at_thirty_seconds(): void
    {
        Http::fake([self::AI_URL => $this->aiResponds()]);
        $record = AnimalHealthRecord::factory()->failed()->create(['last_attempt_at' => now()]);

        $this->retry($record)->assertSessionHasErrors(['retry' => 'Please wait 30 seconds before trying again.']);
        Http::assertNothingSent();

        $this->travel(AnimalHealthRecord::RETRY_COOLDOWN_SECONDS - 1)->seconds();
        $this->retry($record)->assertSessionHasErrors(['retry' => 'Please wait 1 second before trying again.']);
        Http::assertNothingSent();
        $this->assertSame(1, $record->fresh()->attempt_count);

        $this->travel(1)->seconds();
        $this->retry($record)->assertSessionHasNoErrors();
        $this->assertSame([AnimalHealthRecord::STATUS_COMPLETED, 2], [$record->fresh()->status, $record->fresh()->attempt_count]);
    }

    public function test_a_check_stuck_in_processing_can_be_retried_but_a_running_one_cannot(): void
    {
        Http::fake([self::AI_URL => $this->aiResponds()]);
        $running = AnimalHealthRecord::factory()->processing()->create();
        $stuck = AnimalHealthRecord::factory()->processing()->create(['last_attempt_at' => now()->subSeconds(AnimalHealthRecord::STALE_AFTER_SECONDS)]);

        $this->retry($running)->assertSessionHasErrors(['retry' => 'Guidance for this check is being prepared. Please wait.']);
        Http::assertNothingSent();

        $this->retry($stuck)->assertSessionHasNoErrors();
        $this->assertSame([AnimalHealthRecord::STATUS_COMPLETED, 2], [$stuck->fresh()->status, $stuck->fresh()->attempt_count]);
    }

    public function test_a_check_out_of_attempts_cannot_be_retried(): void
    {
        $record = AnimalHealthRecord::factory()->failed(attempts: AnimalHealthRecord::MAX_ATTEMPTS)->create();

        $this->retry($record)->assertSessionHasErrors(['retry' => 'No more tries are left for this request. You can make a new request.']);

        $this->assertSame(AnimalHealthRecord::MAX_ATTEMPTS, $record->fresh()->attempt_count);
        Http::assertNothingSent();
    }

    public function test_at_most_three_attempts_are_ever_made_in_total(): void
    {
        Http::fake([self::AI_URL => Http::response(['error' => ['status' => 'X', 'message' => 'down']], 500)]);
        $record = AnimalHealthRecord::factory()->create(); // attempt 1 comes from the first real try below
        app(AnimalHealthService::class)->process($record);

        foreach ([2, 3] as $expected) {
            $this->travel(AnimalHealthRecord::RETRY_COOLDOWN_SECONDS)->seconds();
            $this->retry($record)->assertSessionHasNoErrors();
            $this->assertSame($expected, $record->fresh()->attempt_count);
        }

        $this->travel(AnimalHealthRecord::RETRY_COOLDOWN_SECONDS)->seconds();
        $this->retry($record)->assertSessionHasErrors('retry');
        $this->assertSame(AnimalHealthRecord::MAX_ATTEMPTS, $record->fresh()->attempt_count);
        Http::assertSentCount(3);
    }

    // ---- retries that are never allowed ----

    public function test_a_completed_check_cannot_be_retried_and_keeps_its_guidance(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->create();
        $before = $record->fresh()->only(['status', 'attempt_count', 'guidance']);

        $this->retry($record)->assertSessionHasErrors(['retry' => 'This check already has its guidance.']);

        $this->assertSame($before, $record->fresh()->only(['status', 'attempt_count', 'guidance']));
        Http::assertNothingSent();
    }

    /** @return array<string, array{0: callable}> */
    public static function emergencyRecords(): array
    {
        $emergency = AnimalHealthRecord::URGENCY_EMERGENCY;

        return [
            'skipped' => [fn () => AnimalHealthRecord::factory()->skipped()->create()],
            'emergency left pending' => [fn () => AnimalHealthRecord::factory()->create(['urgency' => $emergency])],
            'emergency failed, cooldown over' => [fn () => AnimalHealthRecord::factory()->failed()->create(['urgency' => $emergency])],
            'emergency completed' => [fn () => AnimalHealthRecord::factory()->completed()->create(['urgency' => $emergency])],
        ];
    }

    #[DataProvider('emergencyRecords')]
    public function test_an_emergency_can_never_be_retried_whatever_its_status(callable $make): void
    {
        $record = $make();
        $before = $record->fresh()->only(['status', 'attempt_count', 'guidance', 'urgency']);

        $this->retry($record)->assertSessionHasErrors(['retry' => 'Emergency checks are not sent to the AI. Contact a veterinarian now.']);

        $this->assertSame($before, $record->fresh()->only(array_keys($before)));
        Http::assertNothingSent();
    }

    public function test_the_service_itself_refuses_an_emergency_so_no_other_caller_can_send_it_to_the_ai(): void
    {
        $record = AnimalHealthRecord::factory()->failed()->create(['urgency' => AnimalHealthRecord::URGENCY_EMERGENCY]);

        $this->assertFalse(app(AnimalHealthService::class)->process($record));
        Http::assertNothingSent();
    }

    // ---- two requests at once, and late answers ----

    public function test_a_second_request_while_the_first_is_waiting_for_the_ai_uses_no_attempt_and_sends_nothing(): void
    {
        $record = AnimalHealthRecord::factory()->failed()->create();
        $sameRowInAnotherRequest = AnimalHealthRecord::find($record->id);
        $secondResult = null;

        // While the first request is waiting for the (fake) AI, a second one for the same check arrives.
        Http::fake([self::AI_URL => function () use ($sameRowInAnotherRequest, &$secondResult) {
            $secondResult = app(AnimalHealthService::class)->process($sameRowInAnotherRequest);

            return $this->aiResponds();
        }]);

        $this->assertTrue(app(AnimalHealthService::class)->process($record));

        $this->assertFalse($secondResult, 'the second request could not claim the check');
        Http::assertSentCount(1);
        $this->assertSame([AnimalHealthRecord::STATUS_COMPLETED, 2], [$record->fresh()->status, $record->fresh()->attempt_count], 'only ONE attempt was used');
    }

    public function test_a_late_answer_from_a_superseded_attempt_cannot_overwrite_a_newer_one(): void
    {
        $record = AnimalHealthRecord::factory()->create();

        // While attempt 1 waits for the AI, the record is reclaimed as attempt 2 (as after a stuck attempt).
        Http::fake([self::AI_URL => function () use ($record) {
            DB::table('animal_health_records')->where('id', $record->id)->update(['attempt_count' => 2, 'last_attempt_at' => now()]);

            return $this->aiResponds();
        }]);

        $this->assertTrue(app(AnimalHealthService::class)->process($record));

        $fresh = $record->fresh();
        $this->assertSame([AnimalHealthRecord::STATUS_PROCESSING, 2, null], [$fresh->status, $fresh->attempt_count, $fresh->guidance], 'attempt 2 is left alone');
    }

    public function test_a_retry_whose_answer_says_the_photo_is_unusable_keeps_only_the_verdict(): void
    {
        Http::fake([self::AI_URL => $this->aiResponds($this->answer(['photo_assessment' => 'unclear', 'summary' => 'MISLEADING-SUMMARY about a healthy animal.']))]);
        $record = AnimalHealthRecord::factory()->withPhoto()->failed()->create();

        $this->retry($record);

        $this->assertSame(['photo_assessment' => 'unclear'], $record->fresh()->guidance);
        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))->assertDontSee('MISLEADING')->assertSee('The photo could not be used');
    }
}
