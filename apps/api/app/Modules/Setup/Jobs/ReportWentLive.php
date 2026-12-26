<?php

declare(strict_types=1);

namespace App\Modules\Setup\Jobs;

use App\Support\Http\ControlPlaneClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Tells the control plane a workspace went live, for HQ's pilot board (Sprint 49A, ADR-0141). */
final class ReportWentLive implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 10;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 300, 900];

    public function __construct(public readonly string $groupId) {}

    public function handle(ControlPlaneClient $controlPlane): void
    {
        $controlPlane->put("directory/groups/{$this->groupId}/live", []);
    }
}
