<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Support\Http\ControlPlaneClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A demo booked on the website, sent to HQ's list (Sprint 30E). */
final class SendDemoRequestToHq implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    /** @param  array{name: string, email: string|null, phone: string|null, company: string|null, day: string, part: string, note: string|null}  $request */
    public function __construct(public readonly string $id, public readonly array $request) {}

    public function handle(ControlPlaneClient $controlPlane): void
    {
        if ((string) config('uwh.control_plane.url') === '') {
            return;
        }
        $controlPlane->put("website/demo-requests/{$this->id}", $this->request);
    }
}
