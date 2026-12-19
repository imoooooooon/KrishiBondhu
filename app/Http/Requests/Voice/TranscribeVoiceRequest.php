<?php

namespace App\Http\Requests\Voice;

use App\Services\VoiceTranscriptionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One short recording from the voice assistant (F23). The route already requires a signed-in user. */
class TranscribeVoiceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // The browser sends at most 10 seconds of 16 kHz mono WAV, which is about 320 KB.
            'audio' => ['required', 'file', 'max:400', 'mimetypes:audio/wav,audio/x-wav,audio/wave,audio/vnd.wave'],
            // The job question being answered, or nothing for a general command.
            'field' => ['nullable', 'string', Rule::in(array_keys(VoiceTranscriptionService::QUESTIONS))],
        ];
    }
}
