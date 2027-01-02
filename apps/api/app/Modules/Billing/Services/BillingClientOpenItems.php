<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Clients\Contracts\ClientOpenItems;

/** A client with issued invoices still owing can't be archived. */
final readonly class BillingClientOpenItems implements ClientOpenItems
{
    public function openFor(string $clientId): ?string
    {
        $invoices = Invoice::query()->where('client_id', $clientId)->where('kind', Invoice::INVOICE)->where('status', Invoice::ISSUED)->get(['id', 'total_minor']);
        if ($invoices->isEmpty()) {
            return null;
        }
        $ids = $invoices->pluck('id')->all();
        /** @var array<string, int> $paid */
        $paid = Payment::query()->whereIn('invoice_id', $ids)->selectRaw('invoice_id, sum(amount_minor) as s')->groupBy('invoice_id')->pluck('s', 'invoice_id')->map(fn ($v): int => (int) $v)->all();
        /** @var array<string, int> $credited */
        $credited = Invoice::query()->whereIn('credited_invoice_id', $ids)->where('status', Invoice::ISSUED)->selectRaw('credited_invoice_id, sum(total_minor) as s')
            ->groupBy('credited_invoice_id')->pluck('s', 'credited_invoice_id')->map(fn ($v): int => (int) $v)->all();
        $open = $invoices->filter(fn (Invoice $i): bool => $i->total_minor - ($paid[$i->id] ?? 0) - ($credited[$i->id] ?? 0) > 0)->count();

        return $open === 0 ? null : $open.' unpaid '.($open === 1 ? 'invoice' : 'invoices');
    }
}
