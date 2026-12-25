<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Jobs;

use App\Modules\Feedback\Models\FeedbackItem;
use App\Support\Http\ControlPlaneClient;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Copies an idea or issue to HQ for triage: what it says and its votes, never who raised it (POPIA). */
final class SendFeedbackToHq implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public readonly string $groupId, public readonly string $itemId) {}

    public function handle(TenantContextManager $tenancy, ControlPlaneClient $controlPlane): void
    {
        if ((string) config('uwh.control_plane.url') === '') {
            return;
        }
        $item = $tenancy->run(new TenantContext($this->groupId), fn (): ?FeedbackItem => FeedbackItem::query()->find($this->itemId));
        if ($item === null) {
            return;
        }
        $controlPlane->put("feedback/{$item->id}", [
            'group_id' => $this->groupId,
            'kind' => $item->kind,
            'title' => $item->title,
            'details' => $item->details,
            'page' => $item->page,
            'votes' => $item->votes,
            'status' => $item->status,
            'credit' => $item->credit_name,
        ]);
        $tenancy->run(new TenantContext($this->groupId), fn () => $item->forceFill(['sent_to_hq_at' => now()])->save());
    }
}
