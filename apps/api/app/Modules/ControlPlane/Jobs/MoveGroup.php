<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Jobs;

use App\Modules\ControlPlane\Services\GroupMover;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Runs one move between cells (Sprint 47A-2). One try: a failed move is called off cleanly, then started again by HQ. */
final class MoveGroup implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public string $moveId) {}

    public function handle(GroupMover $mover): void
    {
        $mover->run($this->moveId);
    }
}
