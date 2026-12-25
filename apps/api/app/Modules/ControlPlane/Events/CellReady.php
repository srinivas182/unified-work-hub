<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A new cell passed its health check and serves traffic (Sprint 47A, ADR-0133). */
final class CellReady
{
    use Dispatchable;

    public function __construct(public string $cellId, public string $cellKey, public ?string $dedicatedGroupId, public bool $moveGroupWhenReady = false) {}
}
