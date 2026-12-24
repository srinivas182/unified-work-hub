<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Support\Http\ControlPlaneClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** A question the website bot couldn't answer, with emails and numbers taken out, for HQ to answer next time (Sprint 30E). */
final class SendWebsiteQuestionToHq implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public readonly string $question) {}

    public function handle(ControlPlaneClient $controlPlane): void
    {
        if ((string) config('uwh.control_plane.url') === '') {
            return;
        }
        $controlPlane->put('website/questions', ['question' => $this->question]);
    }
}
