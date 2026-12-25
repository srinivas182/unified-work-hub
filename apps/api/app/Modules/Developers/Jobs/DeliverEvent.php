<?php

declare(strict_types=1);

namespace App\Modules\Developers\Jobs;

use App\Modules\Developers\Models\EventDelivery;
use App\Modules\Developers\Services\Webhooks;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sends one signed event to a webhook, retrying for about a day (Sprint 45B). */
final class DeliverEvent implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 8;

    public function __construct(public string $groupId, public string $companyId, public string $deliveryId) {}

    /** @return list<int> seconds between tries */
    public function backoff(): array
    {
        return [60, 300, 1800, 3600, 7200, 21600, 43200];
    }

    public function handle(Webhooks $webhooks, TenantContextManager $tenancy): void
    {
        $delivered = $tenancy->run(new TenantContext($this->groupId, [$this->companyId]), function () use ($webhooks): bool {
            $delivery = EventDelivery::query()->find($this->deliveryId);
            if (! $delivery instanceof EventDelivery || $delivery->status !== 'pending') {
                return true;
            }
            $ok = $webhooks->send($delivery);
            if (! $ok && $this->attempts() >= $this->tries) {
                $delivery->forceFill(['status' => 'failed'])->save();
            }

            return $ok;
        });
        if (! $delivered && $this->attempts() < $this->tries) {
            $this->release($this->backoff()[min($this->attempts() - 1, 6)]);
        }
    }
}
