<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * Cell side: the only party a cell accepts internal requests from is the
 * control plane, with the key from UWH_CONTROL_PLANE_KEY.
 */
final class ConfigSigningKeys implements SigningKeys
{
    public function keyFor(string $keyId): ?string
    {
        $key = config('uwh.control_plane.key');

        return $keyId === 'control-plane' && is_string($key) && $key !== '' ? $key : null;
    }
}
