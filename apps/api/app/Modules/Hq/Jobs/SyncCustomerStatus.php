<?php

declare(strict_types=1);

namespace App\Modules\Hq\Jobs;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Keeps a customer's status in HQ's list in step with their subscription (2 Jan 2027): a customer
 * who starts paying shows as Active, not Trial. Paused, quarantined and suspended customers are
 * left alone: those are HQ's own decisions.
 */
final class SyncCustomerStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 120];

    public function __construct(public readonly string $groupId) {}

    public function handle(Customers $customers): void
    {
        $status = Subscription::query()->where('group_id', $this->groupId)->value('status');
        $want = match ($status) {
            'active', 'past_due' => 'active',
            'trial' => 'trial',
            default => null,
        };
        $customer = $customers->find($this->groupId);
        if ($want === null || $customer === null || ! in_array($customer->status, ['trial', 'active'], true) || $customer->status === $want) {
            return;
        }
        $customers->setStatus($this->groupId, $want, $want === 'active' ? 'Paying for a package' : 'On a free trial');
    }
}
