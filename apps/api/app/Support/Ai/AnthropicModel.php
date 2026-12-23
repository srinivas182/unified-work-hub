<?php

declare(strict_types=1);

namespace App\Support\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Claude through Anthropic's Messages API. API data isn't used to train models. */
final class AnthropicModel implements DocumentReader, LanguageModel
{
    public function available(): bool
    {
        return is_string(config('uwh.ai.anthropic_key')) && config('uwh.ai.anthropic_key') !== '';
    }

    public function read(string $system, string $prompt, string $mime, string $bytes, int $maxTokens = 2000): string
    {
        if (! in_array($mime, self::TYPES, true)) {
            throw AiUnavailable::failed();
        }
        $source = ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode($bytes)];

        return $this->complete($system, [['role' => 'user', 'content' => [
            ['type' => $mime === 'application/pdf' ? 'document' : 'image', 'source' => $source],
            ['type' => 'text', 'text' => $prompt],
        ]]], $maxTokens);
    }

    /** @param  list<array{role: string, content: string|list<array<string, mixed>>}>  $messages */
    public function complete(string $system, array $messages, int $maxTokens = 4000): string
    {
        if (! $this->available()) {
            throw AiUnavailable::notConfigured();
        }
        try {
            $response = Http::timeout(60)->retry(2, 500, throw: false)
                ->withHeaders(['x-api-key' => (string) config('uwh.ai.anthropic_key'), 'anthropic-version' => '2023-06-01'])
                ->post(rtrim((string) config('uwh.ai.anthropic_url'), '/').'/messages', [
                    'model' => (string) config('uwh.ai.model'),
                    'max_tokens' => $maxTokens,
                    'system' => $system,
                    'messages' => $messages,
                ]);
        } catch (\Throwable $e) {
            Log::warning('AI request failed', ['error' => $e->getMessage()]);
            throw AiUnavailable::failed();
        }
        if (! $response->successful()) {
            Log::warning('AI request refused', ['status' => $response->status()]);
            throw AiUnavailable::failed();
        }
        $text = '';
        foreach ((array) $response->json('content', []) as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text') {
                $text .= (string) ($block['text'] ?? '');
            }
        }

        return $text;
    }
}
