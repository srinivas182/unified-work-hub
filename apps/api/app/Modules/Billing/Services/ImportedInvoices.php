<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Invoices that were issued in another accounting system and brought in by a
 * sync (Sprint 36A, ADR-0099). They keep the other system's number and
 * amounts, are issued straight away and post to the books like any invoice.
 * System use: the caller has checked the company and the connection.
 */
final readonly class ImportedInvoices
{
    public function __construct(
        private ClientDirectory $clients,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * @param  array{number: string, issued_on: string, due_on: string|null, client_name: string, client_email: string|null, reference: string|null, source: string,
     *               lines: list<array{description: string, net_minor: int, vat_minor: int, vat_code: string}>}  $doc
     */
    public function import(string $companyId, array $doc): string
    {
        return DB::transaction(function () use ($companyId, $doc): string {
            $client = $this->clients->remember(mb_substr($doc['client_name'], 0, 200), $doc['client_email'], null, $companyId);
            $number = $this->freeNumber($companyId, mb_substr($doc['number'], 0, 40), $doc['source']);
            $net = array_sum(array_column($doc['lines'], 'net_minor'));
            $vat = array_sum(array_column($doc['lines'], 'vat_minor'));
            $invoice = Invoice::query()->create([
                'company_id' => $companyId, 'kind' => Invoice::INVOICE, 'number' => $number, 'status' => Invoice::ISSUED, 'client_id' => $client->id,
                'bill_to' => ['name' => mb_substr($doc['client_name'], 0, 200)] + ($doc['client_email'] !== null ? ['email' => $doc['client_email']] : []) + ($doc['reference'] !== null ? ['reference' => mb_substr($doc['reference'], 0, 100)] : []),
                'title' => 'From '.$doc['source'], 'issued_on' => $doc['issued_on'], 'due_on' => $doc['due_on'], 'prices_include_vat' => false,
                'vat_registered' => $vat !== 0, 'currency' => 'ZAR', 'subtotal_minor' => $net, 'vat_minor' => $vat, 'total_minor' => $net + $vat,
                'lock_version' => 1, 'issued_at' => Carbon::now(),
            ]);
            foreach ($doc['lines'] as $i => $line) {
                InvoiceLine::query()->create([
                    'company_id' => $companyId, 'invoice_id' => $invoice->id, 'position' => $i, 'kind' => 'item', 'description' => mb_substr($line['description'] !== '' ? $line['description'] : 'Item', 0, 500),
                    'item_id' => null, 'quantity_milli' => 1000, 'unit' => null, 'unit_price_minor' => $line['net_minor'], 'discount_bp' => 0,
                    'vat_code' => $line['vat_code'], 'vat_rate_bp' => $line['vat_code'] === 'standard' ? 1500 : 0,
                    'net_minor' => $line['net_minor'], 'vat_minor' => $line['vat_minor'], 'total_minor' => $line['net_minor'] + $line['vat_minor'],
                ]);
            }
            $this->audit->record('billing.invoice.imported', 'invoice', $invoice->id, $companyId, ['after' => ['number' => $number, 'from' => $doc['source'], 'total_minor' => $net + $vat]]);
            $group = (string) $this->tenancy->current()?->groupId;
            DB::afterCommit(fn () => InvoiceIssued::dispatch($group, $companyId, $invoice->id, Invoice::INVOICE, $number, $doc['issued_on'], $client->id, $net, $vat, $net + $vat));

            return $invoice->id;
        });
    }

    /** The other system's number, or with its name added if this company already used that number. */
    private function freeNumber(string $companyId, string $number, string $source): string
    {
        $taken = fn (string $n): bool => Invoice::query()->where('company_id', $companyId)->where('number', $n)->exists();
        if (! $taken($number)) {
            return $number;
        }
        $candidate = $number.' ('.$source.')';
        for ($i = 2; $taken($candidate); $i++) {
            $candidate = $number.' ('.$source.' '.$i.')';
        }

        return $candidate;
    }
}
