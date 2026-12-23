<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\WebhookDelivery;
use App\Modules\Purchasing\Services\Webhooks;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sends one signed update to a supplier's system, retrying for about a day (Sprint 24D). */
final class DeliverWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 8;

    public function __construct(public string $groupId, public string $deliveryId) {}

    /** @return list<int> seconds between tries */
    public function backoff(): array
    {
        return [60, 300, 1800, 3600, 7200, 21600, 43200];
    }

    public function handle(Webhooks $webhooks, TenantContextManager $tenancy, Organisations $organisations): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $delivered = $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($webhooks): bool {
            $delivery = WebhookDelivery::query()->find($this->deliveryId);
            if (! $delivery instanceof WebhookDelivery || $delivery->status !== 'pending') {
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
