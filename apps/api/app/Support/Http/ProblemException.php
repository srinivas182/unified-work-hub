<?php

declare(strict_types=1);

namespace App\Support\Http;

use RuntimeException;

/**
 * An expected, user-facing API error with a stable problem type, rendered as
 * RFC 9457 problem details. Use plain language in title and detail.
 */
final class ProblemException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $extra  Additional members, e.g. `retry_after`.
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $type,
        public readonly string $title,
        public readonly string $detail,
        public readonly array $extra = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($detail);
    }

    public static function tooManyAttempts(int $retryAfterSeconds): self
    {
        return new self(429, 'too-many-requests', 'Too many attempts',
            'Please wait a little and try again.', ['retry_after' => $retryAfterSeconds],
            ['Retry-After' => (string) $retryAfterSeconds]);
    }
}
