<?php

namespace Tests\Feature\Voice;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** F23 transcription. Gemini is always faked: no test sends a recording or uses the API quota. */
class TranscribeVoiceTest extends TestCase
{
    use RefreshDatabase;

    private const WAV = 'RIFF-test-recording';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.gemini.api_key' => 'test-key-never-real', 'services.gemini.model' => 'gemini-test-model']);
    }

    private function fakeAnswer(string $modelText): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'status' => 'completed',
            'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $modelText]]]],
        ])]);
    }

    private function send(array $data = [], string $name = 'voice.wav'): TestResponse
    {
        return $this->actingAs(User::factory()->withRoles(Role::FARMER)->create())->postJson(
            route('voice.transcribe'),
            $data + ['audio' => UploadedFile::fake()->createWithContent($name, self::WAV)],
        );
    }

    public function test_a_command_is_sent_as_audio_with_the_bangla_vocabulary_and_returned_as_text(): void
    {
        $this->fakeAnswer('{"transcript": " আলুর  দাম কত? "}');

        $this->send()->assertOk()->assertExactJson(['text' => 'আলুর দাম কত?']);

        Http::assertSent(function (Request $request) {
            [$prompt, $audio] = $request['input'];

            return $audio === ['type' => 'audio', 'mime_type' => 'audio/wav', 'data' => base64_encode(self::WAV)]
                && str_contains($prompt['text'], 'পেঁয়াজ') && str_contains($prompt['text'], 'শ্রমিক চাই')
                && $request['store'] === false;
        });
    }

    public function test_a_job_answer_uses_its_own_question_instead_of_the_command_vocabulary(): void
    {
        $this->fakeAnswer('{"transcript": "পাঁচ জন"}');

        $this->send(['field' => 'required_workers'])->assertOk()->assertJson(['text' => 'পাঁচ জন']);

        Http::assertSent(fn (Request $request) => str_contains($request['input'][0]['text'], 'কতজন শ্রমিক লাগবে?')
            && ! str_contains($request['input'][0]['text'], 'কাছের বাজার'));
    }

    public function test_no_clear_speech_is_an_empty_text_and_not_an_error(): void
    {
        $this->fakeAnswer('{"transcript": ""}');
        $this->send()->assertOk()->assertExactJson(['text' => '']);
    }

    public function test_guests_and_invalid_uploads_never_reach_gemini(): void
    {
        Http::fake();

        $this->postJson(route('voice.transcribe'))->assertUnauthorized();
        $this->send(['audio' => null])->assertJsonValidationErrorFor('audio');
        $this->send(name: 'voice.txt')->assertJsonValidationErrorFor('audio');
        $this->send(['audio' => UploadedFile::fake()->create('voice.wav', 401, 'audio/wav')])->assertJsonValidationErrorFor('audio');
        $this->send(['field' => 'password'])->assertJsonValidationErrorFor('field');

        Http::assertNothingSent();
    }

    public function test_the_shared_gemini_limit_and_other_failures_have_different_answers(): void
    {
        Http::fakeSequence('generativelanguage.googleapis.com/*')
            ->push(['error' => ['message' => 'Rate limit exceeded']], 429)
            ->push(['error' => ['message' => 'Internal']], 500)
            ->push(['status' => 'completed', 'steps' => [
                ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'not json']]],
            ]]);

        $this->send()->assertStatus(429)->assertExactJson(['error' => 'rate_limited']);
        $this->send()->assertStatus(503)->assertExactJson(['error' => 'provider_error']);
        $this->send()->assertStatus(503)->assertExactJson(['error' => 'invalid_response']);
    }

    public function test_one_person_can_send_ten_recordings_a_minute(): void
    {
        $this->fakeAnswer('{"transcript": "বাজারদর"}');
        $this->actingAs(User::factory()->create());
        $clip = fn () => $this->postJson(route('voice.transcribe'), [
            'audio' => UploadedFile::fake()->createWithContent('voice.wav', self::WAV),
        ]);

        for ($i = 0; $i < 10; $i++) {
            $clip()->assertOk();
        }
        $clip()->assertTooManyRequests();
    }
}
