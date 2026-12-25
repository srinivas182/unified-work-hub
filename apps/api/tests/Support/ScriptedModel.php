<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Support\Ai\LanguageModel;

/** A language model that answers from a script, recording what it was sent (Sprint 47B). */
final class ScriptedModel implements LanguageModel
{
    /** @var list<string> */
    public array $replies = [];

    /** @var list<array{system: string, messages: list<array{role: string, content: string}>}> */
    public array $seen = [];

    public function available(): bool
    {
        return true;
    }

    public function complete(string $system, array $messages, int $maxTokens = 4000): string
    {
        $this->seen[] = ['system' => $system, 'messages' => $messages];

        return array_shift($this->replies) ?? '{"reply":"Hmm."}';
    }
}
