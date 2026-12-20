<?php

namespace App\Http\Controllers;

use App\Exceptions\AiGuidanceException;
use App\Http\Requests\Voice\TranscribeVoiceRequest;
use App\Services\VoiceTranscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/** F23: turns one short Bangla recording into text for the voice assistant. The recording is never saved. */
class VoiceTranscriptionController extends Controller
{
    public function __invoke(TranscribeVoiceRequest $request, VoiceTranscriptionService $voice): JsonResponse
    {
        try {
            $text = $voice->transcribe($request->file('audio')->get(), $request->validated('field'));
        } catch (AiGuidanceException $e) {
            // Safe technical details only: never the recording or the spoken words.
            Log::warning('Voice transcription failed', ['error_code' => $e->errorCode] + $e->context);

            return response()->json(
                ['error' => $e->errorCode],
                $e->errorCode === AiGuidanceException::RATE_LIMITED ? 429 : 503,
            );
        }

        return response()->json(['text' => $text]);
    }
}
