<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * Looks up the shared secret for a signed internal request by its key id
 * (a cell id such as `za-1`, or `control-plane`).
 */
interface SigningKeys
{
    public function keyFor(string $keyId): ?string;
}
