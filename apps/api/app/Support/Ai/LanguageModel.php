<?php

declare(strict_types=1);

namespace App\Support\Ai;

use App\Support\Http\ProblemException;

/**
 * A language model that drafts things for people to check (ADR-0011: AI drafts,
 * humans approve). Only what the caller passes is sent; nothing is used for training.
 */
interface LanguageModel
{
    public function available(): bool;

    /**
     * @param  list<array{role: string, content: string}>  $messages
     *
     * @throws ProblemException when unavailable (see AiUnavailable)
     */
    public function complete(string $system, array $messages, int $maxTokens = 4000): string;
}
