<?php

declare(strict_types=1);

namespace App\Support\Ai;

use App\Support\Http\ProblemException;

/**
 * Reads a photo or PDF (a quote, a delivery note, a supplier invoice) and
 * answers in text, for a person to check (ADR-0011). Only the file passed is
 * sent; nothing is used for training.
 */
interface DocumentReader
{
    /** File types the reader accepts. */
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];

    public function available(): bool;

    /** @throws ProblemException when unavailable (see AiUnavailable) */
    public function read(string $system, string $prompt, string $mime, string $bytes, int $maxTokens = 2000): string;
}
