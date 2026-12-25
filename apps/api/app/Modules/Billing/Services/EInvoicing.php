<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;

/**
 * Getting ready for SARS e-invoicing (Sprint 45D, ADR-0130). SARS's rules
 * aren't final, so nothing is sent to SARS or an access point yet. This
 * shows how many recent invoices would already be valid Peppol BIS Billing
 * 3.0 e-invoices, what to fix (grouped, with counts), where SARS stands,
 * and exports the ready ones as UBL XML for accountants and pilots.
 */
final readonly class EInvoicing
{
    /** Plain names for what's missing. */
    private const FIELDS = [
        'seller_vat' => 'Your VAT number', 'seller_id' => 'Your company registration number', 'seller_address' => 'Your business address',
        'buyer_name' => 'The client’s name', 'buyer_reference' => 'The client’s order number or email', 'credited_invoice' => 'Which invoice a credit note is for',
    ];

    public function __construct(private BillingAccess $access, private EInvoices $einvoices) {}

    /** @return array<string, mixed> */
    public function readiness(string $companyId, int $days): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s invoices.');
        $invoices = $this->issued($companyId, Quotes::today()->subDays($days)->toDateString(), Quotes::today()->toDateString());
        $fixes = [];
        $ready = 0;
        $examples = [];
        foreach ($invoices as $invoice) {
            $missing = $this->einvoices->missing($invoice);
            if ($missing === []) {
                $ready++;

                continue;
            }
            foreach ($missing as $m) {
                $fixes[$m['field']] ??= ['field' => $m['field'], 'label' => self::FIELDS[$m['field']] ?? $m['field'], 'fix' => $m['fix'], 'count' => 0, 'invoices' => []];
                $fixes[$m['field']]['count']++;
                if (count($fixes[$m['field']]['invoices']) < 5) {
                    $fixes[$m['field']]['invoices'][] = ['id' => $invoice->id, 'number' => $invoice->number];
                }
            }
            if (count($examples) < 5) {
                $examples[] = ['id' => $invoice->id, 'number' => $invoice->number, 'missing' => count($missing)];
            }
        }
        usort($fixes, fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        $total = count($invoices);

        return ['days' => $days, 'total' => $total, 'ready' => $ready, 'percent' => $total > 0 ? (int) floor($ready * 100 / $total) : null,
            'fixes' => $fixes, 'sars' => self::sars(), 'standard' => 'Peppol BIS Billing 3.0 (EN 16931), UBL 2.1'];
    }

    /**
     * The ready invoices and credit notes of a period, as UBL XML files in a zip, with a list of what was left out and why.
     *
     * @return array{name: string, path: string, count: int, skipped: int}
     */
    public function export(string $companyId, string $from, string $to): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s invoices.');
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 400) {
            throw new ProblemException(422, 'period-too-long', 'Choose a shorter period', 'Export up to about a year at a time.');
        }
        $path = sys_get_temp_dir().'/uwh-einv-'.bin2hex(random_bytes(16)).'.zip';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::EXCL);
        $skipped = ['Number,Reason'];
        $count = 0;
        foreach ($this->issued($companyId, $from, $to) as $invoice) {
            $missing = $this->einvoices->missing($invoice);
            if ($missing !== []) {
                $skipped[] = '"'.str_replace('"', '""', (string) $invoice->number).'","'.str_replace('"', '""', $missing[0]['fix']).'"';

                continue;
            }
            $zip->addFromString(($invoice->kind === Invoice::CREDIT_NOTE ? 'Credit note ' : 'Invoice ').preg_replace('/[^A-Za-z0-9 ._-]/', '', (string) $invoice->number).'.xml', $this->einvoices->xml($invoice));
            $count++;
        }
        if (count($skipped) > 1) {
            $zip->addFromString('Not ready.csv', implode("\n", $skipped)."\n");
        }
        if ($count === 0 && count($skipped) === 1) {
            $zip->addFromString('README.txt', "No issued invoices or credit notes between {$from} and {$to}.\n");
        }
        $zip->close();

        return ['name' => "E-invoices {$from} to {$to}.zip", 'path' => $path, 'count' => $count, 'skipped' => count($skipped) - 1];
    }

    /**
     * Where SARS stands, in plain words. Kept in config so HQ can update it the day SARS publishes final rules.
     *
     * @return array{status: string, summary: string, checked_on: string, link: string}
     */
    public static function sars(): array
    {
        return [
            'status' => (string) config('uwh.einvoicing.sars_status', 'not-final'),
            'summary' => (string) config('uwh.einvoicing.sars_summary'),
            'checked_on' => (string) config('uwh.einvoicing.sars_checked_on'),
            'link' => (string) config('uwh.einvoicing.sars_link'),
        ];
    }

    /** @return list<Invoice> */
    private function issued(string $companyId, string $from, string $to): array
    {
        return array_values(Invoice::query()->where('company_id', $companyId)->where('status', 'issued')->whereNotNull('number')
            ->whereBetween('issued_on', [$from, $to])->orderBy('issued_on')->limit(5000)->get()->all());
    }
}
