<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Support\Identifiers\Identifier;
use RuntimeException;

/**
 * Keyed hash (HMAC-SHA-256) of a normalised email address or cell number.
 * The key never leaves the control plane, so a copy of the table alone
 * reveals nothing (ADR-0013).
 */
final class FinderHasher
{
    public function hash(string $identifier): ?string
    {
        $parsed = Identifier::parse($identifier);
        if ($parsed === null) {
            return null;
        }

        $key = config('uwh.control_plane.finder_key');
        if (! is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('UWH_FINDER_KEY must be set (at least 32 characters).');
        }

        return hash_hmac('sha256', $parsed->type.':'.$parsed->value, $key);
    }
}
