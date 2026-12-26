<?php

declare(strict_types=1);

namespace App\Support\Security\Alerts;

use App\Support\Http\ControlPlaneClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Event;

/**
 * Takes a security alert to HQ (Sprint 54D). On a cell it's a signed call to
 * the control plane; on the control plane itself, HQ hears it directly.
 */
final class SendSecurityAlert implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 1800];

    /** @param array<string, scalar|null> $context */
    public function __construct(
        public readonly string $id,
        public readonly string $kind,
        public readonly string $severity,
        public readonly string $summary,
        public readonly array $context,
        public readonly ?string $groupId,
    ) {}

    public function handle(ControlPlaneClient $controlPlane): void
    {
        $body = ['kind' => $this->kind, 'severity' => $this->severity, 'summary' => $this->summary, 'context' => $this->context, 'group_id' => $this->groupId];
        if (config('uwh.role') === 'control-plane' || config('uwh.security_alerts') === 'local' || (string) config('uwh.control_plane.url') === '') {
            Event::dispatch(new SecurityAlertRaised($this->id, (string) config('uwh.cell', 'control-plane'), $body));

            return;
        }
        $controlPlane->put("security-alerts/{$this->id}", $body)->throw();
    }
}
