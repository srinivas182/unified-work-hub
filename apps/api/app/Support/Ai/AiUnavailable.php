<?php

declare(strict_types=1);

namespace App\Support\Ai;

use App\Support\Http\ProblemException;

/** The AI service isn't configured or didn't answer: callers show a plain message and nothing changes. */
final class AiUnavailable
{
    public static function notConfigured(): ProblemException
    {
        return new ProblemException(503, 'ai-unavailable', 'AI isn’t switched on yet', 'Drafting with AI isn’t switched on for this workspace yet. You can still build it in the builder.');
    }

    public static function failed(): ProblemException
    {
        return new ProblemException(503, 'ai-unavailable', 'AI didn’t answer', 'The AI service didn’t answer. Please try again in a minute.');
    }
}
