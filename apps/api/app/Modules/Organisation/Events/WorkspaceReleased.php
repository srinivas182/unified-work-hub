<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** HQ lifted a quarantine (Sprint 31C): held messages can go out now. */
final readonly class WorkspaceReleased
{
    use Dispatchable;

    public function __construct(public string $groupId) {}
}
