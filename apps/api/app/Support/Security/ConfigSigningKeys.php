<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * Keys a cell accepts internal requests from: the control plane, and the edge
 * (Cloudflare Workers, e.g. inbound email for forwarding addresses).
 */
final class ConfigSigningKeys implements SigningKeys
{
    public function keyFor(string $keyId): ?string
    {
        $key = match ($keyId) {
            'control-plane' => config('uwh.control_plane.key'),
            'edge' => config('uwh.edge.key'),
            default => null,
        };

        return is_string($key) && $key !== '' ? $key : null;
    }
}
