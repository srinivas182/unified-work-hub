<?php

declare(strict_types=1);

namespace App\Support\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Any OpenAI-compatible transcription endpoint (`/audio/transcriptions`):
 * OpenAI's API or a self-hosted Whisper server. Audio is sent only to transcribe it.
 */
final class WhisperTranscriber implements Transcriber
{
    public function available(): bool
    {
        return is_string(config('uwh.ai.transcribe_url')) && config('uwh.ai.transcribe_url') !== '';
    }

    public function transcribe(string $audio, string $filename, string $mime): string
    {
        if (! $this->available()) {
            throw AiUnavailable::notConfigured();
        }
        try {
            $request = Http::timeout(90)->attach('file', $audio, $filename, ['Content-Type' => $mime]);
            if (is_string(config('uwh.ai.transcribe_key')) && config('uwh.ai.transcribe_key') !== '') {
                $request = $request->withToken((string) config('uwh.ai.transcribe_key'));
            }
            $response = $request->post(rtrim((string) config('uwh.ai.transcribe_url'), '/').'/audio/transcriptions', [
                'model' => (string) config('uwh.ai.transcribe_model'),
                'response_format' => 'json',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Transcription failed', ['error' => $e->getMessage()]);
            throw AiUnavailable::failed();
        }
        if (! $response->successful()) {
            throw AiUnavailable::failed();
        }

        return trim((string) $response->json('text', ''));
    }
}
