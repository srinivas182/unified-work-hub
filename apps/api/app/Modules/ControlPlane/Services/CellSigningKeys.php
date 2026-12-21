<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Models\Cell;
use App\Support\Security\SigningKeys;

/** Control plane side: each cell signs with its own key, stored encrypted. */
final class CellSigningKeys implements SigningKeys
{
    public function keyFor(string $keyId): ?string
    {
        $cell = Cell::query()->where('key', $keyId)->where('status', '!=', 'closed')->first();

        return $cell?->signing_key;
    }
}
