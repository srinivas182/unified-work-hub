<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Contracts\JobPurchases;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\SupplierInvoice;

/** Spend and open orders per job for costing (Sprint 24C). Uses the order's net amount: input VAT is claimed back. */
final readonly class JobPurchaseTotals implements JobPurchases
{
    public function forJobs(array $jobIds): array
    {
        if ($jobIds === []) {
            return [];
        }
        $orders = PurchaseOrder::query()->whereIn('job_id', $jobIds)
            ->whereIn('status', [PurchaseOrder::SENT, PurchaseOrder::PART_RECEIVED, PurchaseOrder::RECEIVED, PurchaseOrder::CLOSED])
            ->get(['id', 'job_id', 'status', 'subtotal_minor']);
        $invoiced = SupplierInvoice::query()->where('status', SupplierInvoice::CONFIRMED)->whereIn('order_id', $orders->pluck('id'))
            ->groupBy('order_id')->selectRaw('order_id, sum(subtotal_minor) as net')->pluck('net', 'order_id')->map(fn ($v): int => (int) $v);
        $out = [];
        foreach ($orders as $o) {
            /** @var PurchaseOrder $o */
            $jobId = (string) $o->job_id;
            $out[$jobId] ??= ['spent_minor' => 0, 'committed_minor' => 0];
            $spent = (int) ($invoiced[$o->id] ?? 0);
            $out[$jobId]['spent_minor'] += $spent;
            if ($o->status !== PurchaseOrder::CLOSED) {
                $out[$jobId]['committed_minor'] += max(0, $o->subtotal_minor - $spent);
            }
        }

        return $out;
    }

    public function jobOfOrder(string $orderId): ?string
    {
        $job = PurchaseOrder::query()->whereKey($orderId)->value('job_id');

        return $job === null ? null : (string) $job;
    }
}
