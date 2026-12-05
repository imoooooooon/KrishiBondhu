<?php

namespace Tests\Feature\AnimalHealth;

use App\Exceptions\AiGuidanceException;
use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\AnimalHealthUrgencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * F17 T7: every farmer-facing F17 page in Bangla. The AI service is ALWAYS faked (never a real request). The farmer's own
 * words and the AI's text are not translated by us, so the fixtures use Bangla text for those and only our labels are checked.
 */
class AnimalHealthBanglaTest extends TestCase
{
    use RefreshDatabase;

    private const AI_URL = 'generativelanguage.googleapis.com/*';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['services.gemini.api_key' => 'test-key-never-real', 'services.gemini.model' => 'gemini-test-model']);
        $this->freezeSecond();
    }

    private function bnFarmer(): User
    {
        return User::factory()->withRoles(Role::FARMER)->create(['locale' => 'bn']);
    }

    /** @return list<string> Translation keys looked up while $render runs that have no Bangla text. */
    private function untranslatedKeys(callable $render): array
    {
        $missing = [];
        Lang::handleMissingKeysUsing(function (string $key) use (&$missing) {
            $missing[] = $key;

            return $key;
        });
        try {
            $render();
        } finally {
            Lang::handleMissingKeysUsing(null);
        }

        // Laravel's own validation/auth/pagination files are not part of our lang/bn.json.
        return array_values(array_unique(array_filter($missing, fn ($key) => ! preg_match('/^(validation|auth|pagination|passwords)\./', $key))));
    }

    private function aiResponds(array $answer)
    {
        return Http::response(['status' => 'completed', 'model' => 'gemini-test-model', 'steps' => [['type' => 'model_output',
            'content' => [['type' => 'text', 'text' => json_encode($answer)]]]]]);
    }

    private function validAnswer(): array
    {
        return ['photo_assessment' => 'no_photo', 'summary' => 'ok', 'possible_causes' => [], 'safe_care' => ['ok'],
            'warning_signs' => ['ok'], 'limitations' => ['ok'], 'urgent_vet_advised' => false];
    }

    public function test_the_form_is_in_bangla_with_every_choice_and_the_privacy_disclosure(): void
    {
        $farmer = $this->bnFarmer();

        $missing = $this->untranslatedKeys(fn () => $this->actingAs($farmer)->get(route('guidance.animal-health.create'))
            ->assertOk()
            ->assertSee('পশু পরীক্ষা করুন')
            ->assertSee('এখানে জমা থাকে')
            ->assertSee('Google Gemini-তে পাঠানো হয়')
            ->assertSee('খুব জোরে শ্বাস নিচ্ছে, মুখ খোলা বা জিভ বের করা')   // a symptom choice
            ->assertSee('অল্প বয়সী (বাছুর বা ছাগলছানা)')                      // an age choice
            ->assertSee('এক সপ্তাহের বেশি')                                     // a duration choice
            ->assertSee('স্বাভাবিকের চেয়ে কম পানি পান করছে')                    // a drinking choice
            ->assertSee('গাভী')
            ->assertSee('ছাগল')
            ->assertDontSee('What is stored and what is sent')
            ->assertDontSee('Breathing very hard'));

        $this->assertSame([], $missing, 'these keys have no Bangla text in lang/bn.json');
    }

    public function test_the_emergency_checklist_on_the_form_keeps_its_strength_in_bangla(): void
    {
        $this->actingAs($this->bnFarmer())->get(route('guidance.animal-health.create'))
            ->assertSee('অপেক্ষা না করে এখনই পশু ডাক্তারের সঙ্গে যোগাযোগ করুন')
            ->assertSee('উঠে দাঁড়াতে পারছে না')
            ->assertSee('প্রচণ্ড রক্তপাত হচ্ছে এবং রক্ত বন্ধ হচ্ছে না')
            ->assertSee('পেট হঠাৎ ফুলে গেছে');
    }

    public function test_validation_messages_and_the_form_attribute_names_are_in_bangla(): void
    {
        $farmer = $this->bnFarmer();

        $this->actingAs($farmer)->from(route('guidance.animal-health.create'))->post(route('guidance.animal-health.store'), [
            'submission_token' => 'not-a-uuid', 'species' => 'horse', 'age_group' => '', 'description' => 'short', 'symptoms' => ['nonsense'],
        ])->assertRedirect(route('guidance.animal-health.create'))->assertSessionHasErrors(['species', 'age_group', 'description', 'symptoms.0', 'submission_token']);

        $errors = session('errors')->getBag('default')->all();
        $text = implode(' ', $errors);
        foreach (['গরু না ছাগল, তা বেছে নিন।', 'সমস্যাটি আরও একটু বিস্তারিত লিখুন', 'বেছে নেওয়া লক্ষণগুলোর একটি তালিকায় নেই', 'এই ফর্মের মেয়াদ শেষ হয়ে গেছে'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertDoesNotMatchRegularExpression('/Choose|Describe|expired|chosen signs/', $text);
        Http::assertNothingSent();
    }

    public function test_the_history_list_and_its_empty_state_are_in_bangla(): void
    {
        $farmer = $this->bnFarmer();

        $this->actingAs($farmer)->get(route('guidance.animal-health.index'))
            ->assertOk()->assertSee('আপনি এখনো কোনো পশু পরীক্ষা করেননি')->assertDontSee('You have not checked an animal yet');

        AnimalHealthRecord::factory()->for($farmer, 'farmer')->completed()->create(['animal_label' => 'লালী']);
        AnimalHealthRecord::factory()->for($farmer, 'farmer')->skipped()->create();
        AnimalHealthRecord::factory()->for($farmer, 'farmer')->failed()->create();

        $missing = $this->untranslatedKeys(fn () => $this->actingAs($farmer)->get(route('guidance.animal-health.index'))
            ->assertOk()->assertSee('আমার পশুর স্বাস্থ্য পরীক্ষা')->assertSee('লালী')->assertSee('এখনই পশু ডাক্তারের সঙ্গে যোগাযোগ করুন'));
        $this->assertSame([], $missing);
    }

    public function test_a_completed_result_is_in_bangla_with_the_ai_label_and_the_photo_privacy_text(): void
    {
        $record = AnimalHealthRecord::factory()->withPhoto()->completed(['summary' => 'আপনার গাভীর পাতলা গোবর হচ্ছে।'])
            ->for($this->bnFarmer(), 'farmer')->create(['locale' => 'bn']);

        $missing = $this->untranslatedKeys(fn () => $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertOk()
            ->assertSee('একজন পশু ডাক্তারের এই পশুটিকে দেখা উচিত')
            ->assertSee('এআই-লেখা পরামর্শ')
            ->assertSee('এআই-তৈরি')
            ->assertSee('আমরা শুধু দেখি উত্তরের কাঠামো ঠিক আছে কি না')
            ->assertSee('আপনার গাভীর পাতলা গোবর হচ্ছে।')
            ->assertSee('সম্ভাব্য কারণ')
            ->assertSee('পশু ডাক্তার আসা পর্যন্ত আপনি যা করতে পারেন')
            ->assertSee('আপনার ছবি। এই ওয়েবসাইটে শুধু আপনি এটি দেখতে পাবেন।')
            ->assertSee('এআই পরামর্শ চাওয়া হলে এই ছবি আপনার উত্তরের সঙ্গে একটি এআই সেবায় (Google Gemini) পাঠানো হতে পারে।')
            ->assertSee('চিকিৎসার রেকর্ড রাখুন')
            ->assertDontSee('AI-written guidance')
            ->assertDontSee('Possible causes'));

        $this->assertSame([], $missing);
    }

    public function test_an_emergency_result_is_in_bangla_and_keeps_every_warning(): void
    {
        $record = AnimalHealthRecord::factory()->skipped()->for($this->bnFarmer(), 'farmer')->create([
            'urgency_reasons' => ['cannot_stand', 'possible_contagious_disease'], 'species' => 'goat',
        ]);

        $missing = $this->untranslatedKeys(fn () => $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertOk()
            ->assertSee('এখনই পশু ডাক্তারের সঙ্গে যোগাযোগ করুন')
            ->assertSee('যে পশু উঠে দাঁড়াতে পারে না, তার এখনই পশু ডাক্তার দরকার।')
            ->assertSee('এই লক্ষণগুলোর কারণে এআই পরামর্শ চাওয়া হয়নি, যাতে আপনার সময় নষ্ট না হয়। অপেক্ষা করবেন না।')
            ->assertSee('ছোঁয়াচে রোগের সম্ভাবনা: সতর্কতা নিন')
            ->assertSee('আক্রান্ত পশু সরাবেন না বা বিক্রি করবেন না')
            ->assertSee(route('vets.index', ['animal' => 'goats']), false)
            ->assertDontSee('Contact a veterinarian now')
            ->assertDontSee('AI-written guidance')
            ->assertDontSee('Try again'));

        $this->assertSame([], $missing);
    }

    public function test_the_temporary_duplicate_emergency_warning_is_in_bangla(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->for($this->bnFarmer(), 'farmer')->create();

        $missing = $this->untranslatedKeys(fn () => $this->withSession(['emergency_notice' => ['record_id' => $record->id, 'reasons' => ['cannot_stand', 'possible_contagious_disease'], 'species' => 'cow']])
            ->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('আপনি এইমাত্র আবার যে উত্তর পাঠিয়েছেন তাতে জরুরি লক্ষণ আছে')
            ->assertSee('অপেক্ষা করবেন না। এই সতর্কতা শুধু একবার দেখানো হয়।')
            ->assertSee('আগের পরামর্শ আপাতত লুকানো আছে')
            ->assertDontSee('এআই-লেখা পরামর্শ'));

        $this->assertSame([], $missing);
    }

    public function test_an_unusable_photo_result_and_a_vet_needed_panel_are_in_bangla(): void
    {
        $record = AnimalHealthRecord::factory()->completed(['photo_assessment' => 'not_the_animal'])->for($this->bnFarmer(), 'farmer')->create();

        $missing = $this->untranslatedKeys(fn () => $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('ছবিটি ব্যবহার করা যায়নি')
            ->assertSee('ছবিটি আপনার গরু বা ছাগলের বলে মনে হচ্ছে না')
            ->assertSee('এখন আপনি যা করতে পারেন')
            ->assertSee('এই পরীক্ষা বলতে পারে না যে আপনার পশু নিরাপদ'));
        $this->assertSame([], $missing);
    }

    public function test_a_failed_result_shows_the_retry_controls_and_the_cooldown_in_bangla(): void
    {
        $farmer = $this->bnFarmer();
        $waiting = AnimalHealthRecord::factory()->failed(AiGuidanceException::RATE_LIMITED)->for($farmer, 'farmer')->create(['last_attempt_at' => now()]);
        $ready = AnimalHealthRecord::factory()->failed(AiGuidanceException::TIMEOUT)->for($farmer, 'farmer')->create();
        $exhausted = AnimalHealthRecord::factory()->failed(AiGuidanceException::TIMEOUT, AnimalHealthRecord::MAX_ATTEMPTS)->for($farmer, 'farmer')->create();

        $missing = $this->untranslatedKeys(function () use ($farmer, $waiting, $ready, $exhausted) {
            $this->actingAs($farmer)->get(route('guidance.animal-health.show', $waiting))
                ->assertSee('এআই সেবা এখন খুব ব্যস্ত')->assertSee('30 সেকেন্ড পরে আবার চেষ্টা করতে পারবেন')->assertDontSee('You can try again');
            $this->actingAs($farmer)->get(route('guidance.animal-health.show', $ready))->assertSee('আবার চেষ্টা করুন')->assertDontSee('Try again');
            $this->actingAs($farmer)->get(route('guidance.animal-health.show', $exhausted))->assertDontSee('Try again');
        });
        $this->assertSame([], $missing);
    }

    public function test_a_refused_retry_explains_itself_in_bangla(): void
    {
        $record = AnimalHealthRecord::factory()->failed()->for($this->bnFarmer(), 'farmer')->create(['last_attempt_at' => now()]);

        $this->actingAs($record->farmer)->post(route('guidance.animal-health.retry', $record))->assertSessionHasErrors('retry');
        $this->assertStringContainsString('সেকেন্ড অপেক্ষা করে আবার চেষ্টা করুন', session('errors')->first('retry'));
        Http::assertNothingSent();
    }

    public function test_the_treatment_integration_is_in_bangla_and_starts_the_existing_form(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->for($this->bnFarmer(), 'farmer')->create(['animal_label' => 'লালী', 'description' => 'লালী গতকাল থেকে কম খাচ্ছে।']);

        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('চিকিৎসার রেকর্ড রাখুন')->assertSee('চিকিৎসার রেকর্ড শুরু করুন')
            ->assertSee('এটি পশু ডাক্তারকে ডাকে না এবং আপনার পশুর চিকিৎসাও করে না');

        $this->actingAs($record->farmer)->post(route('guidance.animal-health.treatment', $record))->assertRedirect(route('treatments.create'))
            ->assertSessionHasInput('subject_name', 'লালী')->assertSessionHasInput('problem', 'লালী গতকাল থেকে কম খাচ্ছে।');
    }

    // ---- the AI is asked in the language stored with the assessment, also when it is retried ----

    public function test_a_retry_asks_the_ai_in_the_stored_language_whatever_language_the_page_is_in(): void
    {
        Http::fake([self::AI_URL => $this->aiResponds($this->validAnswer())]);
        $bangla = AnimalHealthRecord::factory()->failed()->create(['locale' => 'bn']);
        $english = AnimalHealthRecord::factory()->failed()->create(['locale' => 'en']);

        // Bangla assessment retried by a farmer whose account is now English, and the other way round.
        $bangla->farmer->update(['locale' => 'en']);
        $english->farmer->update(['locale' => 'bn']);
        $this->actingAs($bangla->farmer)->post(route('guidance.animal-health.retry', $bangla))->assertSessionHasNoErrors();
        $this->actingAs($english->farmer)->post(route('guidance.animal-health.retry', $english))->assertSessionHasNoErrors();

        $rules = [];
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) use (&$rules) {
            $rules[] = $request['system_instruction'];

            return true;
        });
        $this->assertStringContainsString('simple Bangla', $rules[0]);
        $this->assertStringNotContainsString('simple English', $rules[0]);
        $this->assertStringContainsString('simple English', $rules[1]);
        $this->assertStringNotContainsString('simple Bangla', $rules[1]);
    }

    public function test_every_f17_string_has_a_bangla_translation(): void
    {
        $bn = json_decode(file_get_contents(lang_path('bn.json')), true, flags: JSON_THROW_ON_ERROR);
        $constants = [
            AnimalHealthRecord::SYMPTOMS, AnimalHealthRecord::SPECIES, AnimalHealthRecord::AGE_GROUPS, AnimalHealthRecord::DURATIONS,
            AnimalHealthRecord::EATING, AnimalHealthRecord::DRINKING, AnimalHealthUrgencyService::REASONS,
        ];
        $missing = [];
        foreach ($constants as $list) {
            foreach ($list as $english) {
                if (! isset($bn[$english])) {
                    $missing[] = $english;
                }
            }
        }

        $this->assertSame([], $missing);
    }
}
