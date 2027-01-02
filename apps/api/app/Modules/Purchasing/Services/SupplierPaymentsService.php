<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Purchasing\Contracts\SupplierPayments;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Supplier payments for the books (Sprint R3): bank lines matched in Accounting pay invoices here too. */
final readonly class SupplierPaymentsService implements SupplierPayments
{
    public function __construct(private Payables $payables, private AuditTrail $audit) {}

    public function paidFromBank(string $invoiceId, int $amountMinor, string $paidOn, ?string $reference, string $bankLineId): string
    {
        return DB::transaction(function () use ($invoiceId, $amountMinor, $paidOn, $reference, $bankLineId): string {
            $i = SupplierInvoice::query()->whereKey($invoiceId)->where('status', SupplierInvoice::CONFIRMED)->lockForUpdate()->first()
                ?? throw new ProblemException(404, 'not-found', 'Not found', 'That supplier invoice isn’t confirmed.');
            $payment = $this->payables->settle($i, $amountMinor, $paidOn, $reference, SupplierPayment::BANK, null, $bankLineId, null, true);
            $this->audit->record('purchasing.payment.paid_from_bank', 'supplier_invoice', $i->id, $i->company_id, ['after' => ['amount_minor' => $amountMinor, 'paid_on' => $paidOn]]);

            return $payment->id;
        });
    }

    public function bankMatchUndone(string $bankLineId): void
    {
        DB::transaction(function () use ($bankLineId): void {
            $p = SupplierPayment::query()->where('bank_line_id', $bankLineId)->whereNull('removed_at')->first();
            if (! $p instanceof SupplierPayment) {
                return;
            }
            $i = SupplierInvoice::query()->whereKey($p->invoice_id)->lockForUpdate()->firstOrFail();
            $p->forceFill(['removed_at' => Carbon::now()])->save();
            $i->paid_minor -= $p->amount_minor;
            if ($i->pay_status === SupplierInvoice::PAY_PAID && $i->paid_minor < $i->total_minor) {
                $i->pay_status = $i->ready_at !== null ? SupplierInvoice::PAY_READY : null; // back to where it was before the bank paid it
            }
            $i->paid_on = $i->paid_minor > 0 ? $i->paid_on : null;
            $i->save();
            $this->audit->record('purchasing.payment.undone', 'supplier_invoice', $i->id, $i->company_id, ['after' => ['from_bank' => true]]);
        });
    }

    public function paidOutsideBank(string $companyId, string $asAt): array
    {
        /** @var array<string, int> */
        return SupplierPayment::query()->where('company_id', $companyId)->whereNull('removed_at')->where('source', '!=', SupplierPayment::BANK)->where('paid_on', '<=', $asAt)
            ->selectRaw('invoice_id, sum(amount_minor) as paid')->groupBy('invoice_id')->pluck('paid', 'invoice_id')->map(fn ($v): int => (int) $v)->all();
    }

    public function paymentsSince(string $companyId, string $from): array
    {
        $payments = SupplierPayment::query()->where('company_id', $companyId)->whereNull('removed_at')->where('source', '!=', SupplierPayment::BANK)->where('paid_on', '>=', $from)->orderBy('paid_on')->get();
        $invoices = SupplierInvoice::query()->whereIn('id', $payments->pluck('invoice_id')->unique()->values())->get()->keyBy('id');

        return array_values($payments->map(function (SupplierPayment $p) use ($invoices): array {
            $i = $invoices[$p->invoice_id] ?? null;

            return ['id' => $p->id, 'invoice_id' => $p->invoice_id, 'supplier_id' => $p->supplier_id, 'supplier' => $i?->supplier_name, 'invoice_number' => $i?->invoice_number,
                'amount_minor' => $p->amount_minor, 'paid_on' => $p->paid_on->toDateString(), 'reference' => $p->reference];
        })->all());
    }
}
