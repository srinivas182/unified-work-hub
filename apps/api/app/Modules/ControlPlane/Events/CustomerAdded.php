<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Events;

/** A cell reported a workspace the directory hadn't seen before (Sprint 29B). Raised after commit. */
final readonly class CustomerAdded
{
    public function __construct(public string $groupId, public ?string $referralCode = null) {}
}
