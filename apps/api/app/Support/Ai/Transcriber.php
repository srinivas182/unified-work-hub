<?php

declare(strict_types=1);

namespace App\Support\Ai;

use App\Support\Http\ProblemException;

/** Speech to text for voice notes (South African English and other languages). */
interface Transcriber
{
    public function available(): bool;

    /** @throws ProblemException when unavailable (see AiUnavailable) */
    public function transcribe(string $audio, string $filename, string $mime): string;
}
