<?php

declare(strict_types=1);

namespace App\Modules\Hq\Listeners;

use App\Modules\ControlPlane\Events\CustomerAdded;
use App\Modules\Hq\Services\SignUpSettings;
use Illuminate\Contracts\Queue\ShouldQueue;

/** A new workspace gets its free trial: no card, no one at HQ needed (Sprint 29B). */
final class StartSignUpTrial implements ShouldQueue
{
    public function __construct(private readonly SignUpSettings $signUps) {}

    public function handle(CustomerAdded $event): void
    {
        $this->signUps->startTrial($event->groupId);
    }
}
