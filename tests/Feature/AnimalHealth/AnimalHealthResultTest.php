<?php

namespace Tests\Feature\AnimalHealth;

use App\Exceptions\AiGuidanceException;
use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** F17 T5: the result page. The urgency panel first, then clearly labelled AI guidance, with every piece of AI text gated. */
class AnimalHealthResultTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->freezeSecond(); // the database keeps whole seconds only; stale and cooldown checks must not cross a second
    }

    private function show(AnimalHealthRecord $record)
    {
        return $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))->assertOk();
    }

    public function test_a_ready_result_shows_the_urgency_first_then_every_labelled_ai_section(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->create();

        $this->show($record)
            ->assertSeeInOrder([
                'A veterinarian should examine this animal',                      // the rule-based panel comes first
                'not a confirmed diagnosis',
                'AI-written guidance', 'AI-generated', 'it is medically correct',
                'Your adult cow has loose dung and is eating less since yesterday.',
                'Possible causes', 'None of them is confirmed.', 'Digestive upset', 'Signs that fit', 'Loose dung and eating less fit this.',
                'What you can do while you wait for the veterinarian', 'Keep clean drinking water within reach.',
                'Contact a veterinarian immediately if you see', 'The cow stops drinking or cannot stand.',
                'What this guidance cannot tell you', 'This is not a diagnosis; a veterinarian must examine the animal.',
            ])
            ->assertDontSee('Try again')
            ->assertDontSee('still being built')
            ->assertDontSee('photo_assessment'); // structured sections, never raw JSON
    }

    public function test_the_ai_never_proves_the_animal_is_safe_and_the_page_says_the_check_is_only_about_format(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->create();

        $this->show($record)
            ->assertSee('We only check that the answer has the right format; we cannot check that it is medically correct.')
            ->assertSee('This check cannot tell that your animal is safe.');
    }

    public function test_empty_possible_causes_are_handled_with_a_clear_message(): void
    {
        $record = AnimalHealthRecord::factory()->completed(['possible_causes' => []])->create();

        $this->show($record)
            ->assertSee('Possible causes')
            ->assertSee('No possible cause could be named from this information. A veterinarian must examine the animal.')
            ->assertDontSee('None of them is confirmed.')
            ->assertSee('What you can do while you wait for the veterinarian');
    }

    public function test_ai_and_farmer_text_is_escaped_and_never_runs_as_html(): void
    {
        $record = AnimalHealthRecord::factory()->completed([
            'summary' => '<script>alert("summary")</script> The animal is eating less.',
            'possible_causes' => [['name' => '<img src=x onerror=alert(1)>', 'matching_signs' => '<b>bold</b> signs']],
            'safe_care' => ['<a href="javascript:alert(1)">click</a>'],
        ])->create(['animal_label' => '<u>Lali</u>', 'description' => '<script>alert("farmer")</script> not eating.']);

        $this->show($record)
            ->assertDontSee('<script>alert("summary")</script>', false)
            ->assertDontSee('<script>alert("farmer")</script>', false)
            ->assertDontSee('<img src=x onerror', false)
            ->assertDontSee('<b>bold</b>', false)
            ->assertDontSee('<a href="javascript:alert(1)">', false)
            ->assertDontSee('<u>Lali</u>', false)
            ->assertSee('&lt;script&gt;alert(&quot;summary&quot;)&lt;/script&gt;', false);
    }

    public function test_an_emergency_never_shows_ai_guidance_or_retry_even_if_guidance_was_somehow_saved(): void
    {
        foreach ([AnimalHealthRecord::factory()->skipped()->create(['guidance' => ['summary' => 'AI-TEXT-FOR-EMERGENCY', 'safe_care' => ['AI-CARE-FOR-EMERGENCY']]]),
            AnimalHealthRecord::factory()->completed(['summary' => 'AI-TEXT-FOR-EMERGENCY'])->create(['urgency' => AnimalHealthRecord::URGENCY_EMERGENCY]),
            AnimalHealthRecord::factory()->failed()->create(['urgency' => AnimalHealthRecord::URGENCY_EMERGENCY])] as $record) {
            $this->show($record)
                ->assertSee('Contact a veterinarian now')
                ->assertDontSee('AI-TEXT-FOR-EMERGENCY')
                ->assertDontSee('AI-CARE-FOR-EMERGENCY')
                ->assertDontSee('AI-written guidance')
                ->assertDontSee('Try again')
                ->assertDontSee(route('guidance.animal-health.retry', $record), false)
                ->assertDontSee('Guidance could not be generated');
        }
    }

    public function test_the_single_ai_gate_is_closed_for_an_emergency_in_the_model_and_on_every_piece_of_ai_text(): void
    {
        $emergency = AnimalHealthRecord::factory()->completed(['summary' => 'AI-TEXT-FOR-EMERGENCY', 'urgent_vet_advised' => true])
            ->create(['urgency' => AnimalHealthRecord::URGENCY_EMERGENCY]);
        $normal = AnimalHealthRecord::factory()->completed(['summary' => 'AI-TEXT-FOR-NORMAL'])->create();

        $this->assertFalse($emergency->showsAiGuidance());
        $this->assertSame([[], null, [], []], [$emergency->possibleCauses(), $emergency->guidanceSummary(), $emergency->guidanceList('safe_care'), $emergency->guidanceList('warning_signs')]);
        $this->assertTrue($normal->showsAiGuidance());
        $this->assertSame('AI-TEXT-FOR-NORMAL', $normal->guidanceSummary());

        // The "see a vet sooner" flag comes from the same answer, so it is hidden together with the rest.
        $this->show($emergency)->assertDontSee('The guidance also suggests seeing a veterinarian sooner')->assertDontSee('AI-TEXT-FOR-EMERGENCY');
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function unusablePhotoVerdicts(): array
    {
        return ['unclear' => ['unclear', 'The photo was not clear enough to judge'], 'not the animal' => ['not_the_animal', 'The photo does not seem to show your cow or goat']];
    }

    #[DataProvider('unusablePhotoVerdicts')]
    public function test_for_an_unusable_photo_only_fixed_application_text_is_shown_even_if_content_is_present(string $verdict, string $fixed): void
    {
        // Content next to an unusable verdict should never exist (it is dropped when saved); the page still refuses to show it.
        $record = AnimalHealthRecord::factory()->completed(['photo_assessment' => $verdict, 'summary' => 'SUPPRESSED-SUMMARY', 'urgent_vet_advised' => true,
            'possible_causes' => [['name' => 'SUPPRESSED-CAUSE', 'matching_signs' => 'x']], 'safe_care' => ['SUPPRESSED-CARE']])->create();

        $this->show($record)
            ->assertSee('The photo could not be used')
            ->assertSee($fixed)
            ->assertSee('Contact a veterinarian. The advice above is based on the signs you reported.')
            ->assertSee('A veterinarian should examine this animal')
            ->assertDontSee('SUPPRESSED')
            ->assertDontSee('AI-written guidance')
            ->assertDontSee('The guidance also suggests seeing a veterinarian sooner');
        $this->assertFalse($record->showsAiGuidance());
        $this->assertSame([[], null, []], [$record->possibleCauses(), $record->guidanceSummary(), $record->guidanceList('safe_care')]);
    }

    public function test_a_damaged_saved_answer_still_renders_safely(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->create();
        $record->forceFill(['guidance' => ['photo_assessment' => 'no_photo', 'summary' => ['not text'], 'possible_causes' => [['name' => 'Half a cause'], 'text'],
            'safe_care' => 'not a list', 'warning_signs' => [['nested'], 'Real warning sign.'], 'limitations' => null]])->save();

        $this->show($record)->assertSee('Real warning sign.')->assertDontSee('Half a cause')->assertDontSee('not a list')
            ->assertSee('No possible cause could be named');
    }

    public function test_ai_advising_a_vet_sooner_is_shown_without_changing_the_urgency(): void
    {
        $record = AnimalHealthRecord::factory()->completed(['urgent_vet_advised' => true])->create();

        $this->show($record)->assertSee('The guidance also suggests seeing a veterinarian sooner');
        $this->assertSame(AnimalHealthRecord::URGENCY_VET_NEEDED, $record->fresh()->urgency);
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
    public function test_a_failure_shows_a_simple_message_the_advice_stays_and_try_again_is_offered(string $code, string $message): void
    {
        $record = AnimalHealthRecord::factory()->failed($code)->create();

        $this->show($record)
            ->assertSee('Guidance could not be generated')
            ->assertSee($message)
            ->assertSee('The advice above still applies.')
            ->assertSee('A veterinarian should examine this animal')
            ->assertSee('Try again')
            ->assertSee('2 tries left for this request.')
            ->assertSee(route('guidance.animal-health.retry', $record), false)
            ->assertDontSee($code)
            ->assertDontSee('AI-written guidance');
    }

    public function test_when_the_tries_are_used_up_there_is_no_try_again_button(): void
    {
        $record = AnimalHealthRecord::factory()->failed(attempts: AnimalHealthRecord::MAX_ATTEMPTS)->create();

        $this->show($record)->assertDontSee('Try again')->assertSee('No more tries are left for this request.');
    }

    public function test_a_pending_check_offers_try_again_and_says_the_advice_still_applies(): void
    {
        $record = AnimalHealthRecord::factory()->create();

        $this->show($record)->assertSee('Guidance has not been generated yet')->assertSee('The advice above still applies.')->assertSee('Try again');
    }

    public function test_a_running_check_reloads_for_a_while_but_a_stuck_one_does_not_reload_forever(): void
    {
        $running = AnimalHealthRecord::factory()->processing()->create();
        $stuck = AnimalHealthRecord::factory()->processing()->create(['last_attempt_at' => now()->subSeconds(AnimalHealthRecord::STALE_AFTER_SECONDS)]);

        $this->show($running)->assertSee('<meta http-equiv="refresh" content="5">', false)->assertSee('Preparing your guidance')->assertDontSee('Try again');
        $this->show($stuck)->assertDontSee('http-equiv="refresh"', false)->assertSee('The last attempt did not finish.')->assertSee('Try again');
    }

    // ---- the temporary "same form sent again" emergency notice ----

    public function test_the_temporary_emergency_notice_shows_only_on_its_own_record_and_hides_the_older_advice(): void
    {
        $mine = AnimalHealthRecord::factory()->completed()->create();
        $other = AnimalHealthRecord::factory()->for($mine->farmer, 'farmer')->completed(['summary' => 'OTHER-CHECK-SUMMARY'])->create();
        $notice = ['record_id' => $mine->id, 'reasons' => ['cannot_stand'], 'species' => 'goat'];

        $this->withSession(['emergency_notice' => $notice])->actingAs($mine->farmer)->get(route('guidance.animal-health.show', $mine))
            ->assertOk()
            ->assertSeeInOrder(['Contact a veterinarian now', 'The answers you just sent again include emergency signs.', 'Earlier guidance is hidden for now'])
            ->assertDontSee('AI-written guidance')
            ->assertSee('An animal that cannot stand needs a veterinarian immediately.')
            ->assertSee(route('vets.index', ['animal' => 'goats']), false);

        // The same flash on ANOTHER record's page is ignored: no warning and no mix-up with that check's advice.
        $this->withSession(['emergency_notice' => $notice])->actingAs($mine->farmer)->get(route('guidance.animal-health.show', $other))
            ->assertOk()
            ->assertDontSee('The answers you just sent again include emergency signs.')
            ->assertDontSee('Earlier guidance is hidden for now')
            ->assertSee('OTHER-CHECK-SUMMARY');
    }

    public function test_the_temporary_notice_keeps_the_contagious_disease_precautions_when_the_new_answers_need_them(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->create();
        $with = ['record_id' => $record->id, 'reasons' => ['cannot_stand', 'possible_contagious_disease'], 'species' => 'cow'];
        $without = ['record_id' => $record->id, 'reasons' => ['cannot_stand'], 'species' => 'cow'];

        $this->withSession(['emergency_notice' => $with])->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('Blisters or sores in the mouth or between the hooves can be a sign of a contagious disease.')
            ->assertSee('Do not move or sell the affected animals')
            ->assertSee('This does not confirm foot-and-mouth disease.');
        $this->withSession(['emergency_notice' => $without])->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('The answers you just sent again include emergency signs.')
            ->assertDontSee('Do not move or sell the affected animals');
    }

    public function test_a_broken_or_foreign_notice_shows_nothing(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->create();

        foreach (['text', ['reasons' => ['cannot_stand']], ['record_id' => $record->id + 1, 'reasons' => ['cannot_stand']], ['record_id' => $record->id, 'reasons' => ['unknown_code']]] as $notice) {
            $this->withSession(['emergency_notice' => $notice])->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
                ->assertOk()->assertDontSee('The answers you just sent again include emergency signs.');
        }
    }

    public function test_the_pre_submission_warning_matches_the_urgency_rules_including_an_unknown_age(): void
    {
        $this->actingAs(User::factory()->withRoles(Role::FARMER)->create())->get(route('guidance.animal-health.create'))
            ->assertSee('is young, or you are not sure how old it is, has diarrhoea and is severely weak');
    }

    public function test_the_temporary_emergency_notice_hides_old_guidance_and_retry_controls_but_keeps_the_original_record(): void
    {
        $completed = AnimalHealthRecord::factory()->completed(['summary' => 'OLD-AI-SUMMARY', 'urgent_vet_advised' => true])->create();
        $failed = AnimalHealthRecord::factory()->failed()->create();
        $before = [$completed->fresh()->getAttributes(), $failed->fresh()->getAttributes()];

        foreach ([$completed, $failed] as $record) {
            $this->withSession(['emergency_notice' => ['record_id' => $record->id, 'reasons' => ['cannot_stand'], 'species' => 'cow']])
                ->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
                ->assertOk()
                ->assertSee('Contact a veterinarian now')
                ->assertSee(route('vets.index', ['animal' => 'cattle']), false)
                ->assertSee('A veterinarian should examine this animal')   // the saved assessment is still shown
                ->assertDontSee('OLD-AI-SUMMARY')
                ->assertDontSee('AI-written guidance')
                ->assertDontSee('also suggests seeing a veterinarian sooner')
                ->assertDontSee('Try again')
                ->assertDontSee(route('guidance.animal-health.retry', $record), false)
                ->assertDontSee('http-equiv="refresh"', false);
        }

        $this->assertSame($before, [$completed->fresh()->getAttributes(), $failed->fresh()->getAttributes()]);
        // Reloading (the notice was one-time; withSession keeps it, so clear it like the real flash) brings the original advice back.
        $this->flushSession();
        $this->show($completed)->assertSee('OLD-AI-SUMMARY');
        $this->show($failed)->assertSee('Try again');
    }

    // ---- the retry button and the cooldown, for every state ----

    private function retryForm(string $html, AnimalHealthRecord $record): array
    {
        preg_match('/<form[^>]*'.preg_quote(route('guidance.animal-health.retry', $record), '/').'[^>]*>(.*?)<\/form>/s', $html, $m);

        return [$m[1] ?? null, (bool) preg_match('/<button[^>]*type="submit"[^>]*\bdisabled\b/', $m[1] ?? '')];
    }

    public function test_a_failed_check_shows_the_remaining_cooldown_a_disabled_button_and_updates_itself(): void
    {
        $record = AnimalHealthRecord::factory()->failed()->create(['last_attempt_at' => now()]);

        $html = $this->show($record)->assertSee('You can try again in 30 seconds.')->assertSee('<meta http-equiv="refresh" content="31">', false)->getContent();
        [$form, $disabled] = $this->retryForm($html, $record);
        $this->assertNotNull($form);
        $this->assertTrue($disabled);

        $this->travel(29)->seconds();
        $html = $this->show($record)->assertSee('You can try again in 1 second.')->assertSee('<meta http-equiv="refresh" content="2">', false)->getContent();
        $this->assertTrue($this->retryForm($html, $record)[1]);

        // At exactly 30 seconds the server allows the attempt, so the page enables the button and stops refreshing.
        $this->travel(1)->seconds();
        $html = $this->show($record)->assertDontSee('You can try again in')->assertDontSee('http-equiv="refresh"', false)->getContent();
        [$form, $disabled] = $this->retryForm($html, $record);
        $this->assertNotNull($form);
        $this->assertFalse($disabled);
    }

    public function test_pending_stuck_and_exhausted_checks_show_the_right_retry_state(): void
    {
        $pending = AnimalHealthRecord::factory()->create();                                  // never tried: no wait
        $stuck = AnimalHealthRecord::factory()->processing()->create(['last_attempt_at' => now()->subSeconds(AnimalHealthRecord::STALE_AFTER_SECONDS)]);
        $exhausted = AnimalHealthRecord::factory()->failed(AiGuidanceException::TIMEOUT, AnimalHealthRecord::MAX_ATTEMPTS)->create(['last_attempt_at' => now()]);

        foreach ([$pending, $stuck] as $record) {
            $html = $this->show($record)->assertDontSee('You can try again in')->assertDontSee('http-equiv="refresh"', false)->getContent();
            [$form, $disabled] = $this->retryForm($html, $record);
            $this->assertNotNull($form);
            $this->assertFalse($disabled);
        }

        // No tries left: no form, no countdown, no refreshing, even right after the last attempt.
        $html = $this->show($exhausted)->assertSee('No more tries are left for this request.')->assertDontSee('You can try again in')->assertDontSee('http-equiv="refresh"', false)->getContent();
        $this->assertNull($this->retryForm($html, $exhausted)[0]);
    }
}
