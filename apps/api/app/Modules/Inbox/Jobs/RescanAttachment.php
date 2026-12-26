<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Jobs;

use App\Modules\Inbox\Models\Attachment;
use App\Modules\Inbox\Services\AttachmentGuard;
use App\Modules\Inbox\Services\InboxContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;

/**
 * Checks again a file that arrived while the malware scanner was unreachable
 * (Sprint 54C): clean opens, infected is deleted and noted, still unreachable
 * tries again in 10 minutes, for up to a day.
 */
final class RescanAttachment implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const DELAY_SECONDS = 600;

    public const MAX_ROUNDS = 144;

    public function __construct(public readonly string $groupId, public readonly ?string $companyId, public readonly string $attachmentId, public readonly int $round = 1) {}

    public function handle(TenantContextManager $tenancy, AttachmentGuard $guard, InboxContext $contexts): void
    {
        $tenancy->run($contexts->for($this->groupId, $this->companyId), function () use ($guard): void {
            $a = Attachment::query()->find($this->attachmentId);
            if ($a === null || $a->scan_status !== 'pending') {
                return;
            }
            $disk = Storage::disk((string) config('uwh.inbox.attachments_disk'));
            $verdict = $guard->verdict((string) $disk->get($a->path));
            if ($verdict === null || $verdict['status'] === 'clean') {
                $a->forceFill(['scan_status' => 'clean'])->save();
            } elseif ($verdict['status'] === 'infected') {
                $disk->delete($a->path);
                $a->forceFill(['scan_status' => 'infected', 'threat' => $verdict['threat'], 'path' => ''])->save();
            } elseif ($this->round < self::MAX_ROUNDS) {
                self::dispatch($this->groupId, $this->companyId, $this->attachmentId, $this->round + 1)->delay(now()->addSeconds(self::DELAY_SECONDS));
            }
        });
    }
}
