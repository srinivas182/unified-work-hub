<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Support\Http\ControlPlaneClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Adds (or removes) a person's email address and cell number to the control
 * plane's workspace finder, which stores only keyed hashes (ADR-0013). The
 * queued payload is encrypted because it carries personal information.
 */
final class SyncPersonToDirectory implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 10;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 300, 900];

    /** @param list<string> $identifiers */
    public function __construct(
        public readonly string $groupId,
        public readonly array $identifiers,
        public readonly bool $remove = false,
    ) {}

    public function handle(ControlPlaneClient $controlPlane): void
    {
        if ($this->identifiers === []) {
            return;
        }

        $controlPlane->put("directory/groups/{$this->groupId}/people", [
            'add' => $this->remove ? [] : $this->identifiers,
            'remove' => $this->remove ? $this->identifiers : [],
        ]);
    }

    /** @return list<string> */
    public static function identifiersOf(?string $email, ?string $phone): array
    {
        return array_values(array_filter([$email, $phone], static fn (?string $v): bool => $v !== null && $v !== ''));
    }
}
