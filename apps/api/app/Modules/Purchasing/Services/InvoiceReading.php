<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Billing\Contracts\BusinessDirectory;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Support\Ai\DocumentReader;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Reads a supplier invoice with the AI and routes it (Sprint 23C, ADR-0052).
 * Nothing is confirmed here: a person checks every invoice (ADR-0011). The
 * company is found from, in order: the order number on the invoice, the
 * VAT number it's billed to, the address it was sent to, or the only
 * company that buys from that supplier.
 */
final readonly class InvoiceReading
{
    private const SYSTEM = 'You read supplier invoices for a South African business. Answer only with JSON: '
        .'{"is_invoice": true if this is a tax invoice or invoice, "supplier_name": string|null, "supplier_vat_number": 10 digits starting with 4, or null, '
        .'"invoice_number": string|null, "invoice_date": "YYYY-MM-DD"|null, "due_date": "YYYY-MM-DD"|null, "order_number": the buyer\'s purchase order number if shown, else null, '
        .'"bill_to_name": string|null, "bill_to_vat_number": string|null, "subtotal": number in rand before VAT|null, "vat": number|null, "total": number|null}. '
        .'Copy numbers exactly as printed; never guess. Leave out bank account numbers and people\'s personal details.';

    public function __construct(
        private DocumentReader $reader,
        private Suppliers $suppliers,
        private BusinessDirectory $business,
        private Organisations $organisations,
    ) {}

    /** Call inside the workspace's context, with all its companies. */
    public function read(SupplierInvoice $invoice, string $bytes, ?string $addressCompanyId): void
    {
        $read = [];
        if (in_array($invoice->file_mime, DocumentReader::TYPES, true) && $this->reader->available()) {
            try {
                $read = self::parse($this->reader->read(self::SYSTEM, 'Read this supplier invoice.', $invoice->file_mime, $bytes, 1200));
            } catch (\Throwable $e) {
                Log::warning('Supplier invoice could not be read', ['invoice' => $invoice->id, 'error' => $e->getMessage()]);
            }
        }
        $invoice->fill([
            'supplier_name' => $read['supplier_name'] ?? $invoice->from_name, 'supplier_vat_number' => $read['supplier_vat_number'] ?? null,
            'invoice_number' => $read['invoice_number'] ?? null, 'invoice_date' => $read['invoice_date'] ?? null, 'due_date' => $read['due_date'] ?? null,
            'order_number_seen' => $read['order_number'] ?? null,
            'subtotal_minor' => $read['subtotal_minor'] ?? 0, 'vat_minor' => $read['vat_minor'] ?? 0, 'total_minor' => $read['total_minor'] ?? 0,
            'vat_charged' => ($read['vat_minor'] ?? 1) !== 0, 'read' => $read,
        ]);
        $invoice->number_key = InvoiceChecks::numberKey($invoice->invoice_number);
        $this->match($invoice, $read['bill_to_vat_number'] ?? null, $addressCompanyId);
        $invoice->status = SupplierInvoice::TO_CHECK;
        $invoice->save();
    }

    /** Finds the supplier, the order and the company. */
    public function match(SupplierInvoice $invoice, ?string $billToVat, ?string $addressCompanyId): void
    {
        $supplier = $invoice->supplier_id !== null ? Supplier::query()->find($invoice->supplier_id) : null;
        if (! $supplier instanceof Supplier) {
            $supplier = $this->suppliers->duplicateOf(['vat_number' => $invoice->supplier_vat_number, 'email' => $invoice->from_email], null);
            if ($supplier === null && $invoice->supplier_name !== null) {
                $found = Supplier::query()->where('archived', false)->whereRaw('lower(name) = ?', [mb_strtolower($invoice->supplier_name)])->first();
                $supplier = $found instanceof Supplier ? $found : null;
            }
            $invoice->supplier_id = $supplier?->id;
        }

        $order = $invoice->order_id !== null ? PurchaseOrder::query()->find($invoice->order_id) : null;
        if (! $order instanceof PurchaseOrder && $invoice->order_number_seen !== null) {
            $candidates = PurchaseOrder::query()->where('number', strtoupper(trim($invoice->order_number_seen)))->where('status', '!=', PurchaseOrder::CANCELLED)->get();
            if ($candidates->count() > 1 && $supplier !== null) {
                $candidates = $candidates->where('supplier_id', $supplier->id)->values();
            }
            $order = $candidates->count() === 1 ? $candidates->first() : null;
        }
        if ($order instanceof PurchaseOrder) {
            $invoice->order_id = $order->id;
            $invoice->supplier_id ??= $order->supplier_id;
        }

        if ($invoice->company_id !== null) {
            return;
        }
        [$company, $how] = match (true) {
            $order instanceof PurchaseOrder => [$order->company_id, 'order'],
            ($byVat = $this->companyWithVat($billToVat)) !== null => [$byVat, 'vat_number'],
            $addressCompanyId !== null => [$addressCompanyId, 'address'],
            $supplier instanceof Supplier && count($supplier->company_ids) === 1 => [$supplier->company_ids[0], 'supplier'],
            default => [null, null],
        };
        $invoice->company_id = $company;
        $invoice->routed_by = $how;
    }

    private function companyWithVat(?string $vat): ?string
    {
        if ($vat === null || preg_match('/^4\d{9}$/', $vat) !== 1) {
            return null;
        }
        foreach ($this->organisations->companyIds() as $id) {
            $d = $this->business->details($id);
            if ($d->vatRegistered && $d->vatNumber === $vat) {
                return $id;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public static function parse(string $answer): array
    {
        $start = strpos($answer, '{');
        $end = strrpos($answer, '}');
        $data = $start !== false && $end !== false ? json_decode(substr($answer, $start, $end - $start + 1), true) : null;
        if (! is_array($data)) {
            return [];
        }
        $text = static fn (mixed $v, int $max): ?string => is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
        $date = static function (mixed $v): ?string {
            if (! is_string($v) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) !== 1) {
                return null;
            }
            try {
                return Carbon::createFromFormat('Y-m-d', $v)?->toDateString();
            } catch (\Throwable) {
                return null;
            }
        };
        $money = static fn (mixed $v): ?int => is_numeric($v) && (float) $v >= 0 && (float) $v < 1e10 ? (int) round((float) $v * 100) : null;
        $vat = static fn (mixed $v): ?string => is_string($v) && preg_match('/^4\d{9}$/', preg_replace('/\s/', '', $v) ?? '') === 1 ? preg_replace('/\s/', '', $v) : null;

        return array_filter([
            'is_invoice' => ($data['is_invoice'] ?? true) !== false,
            'supplier_name' => $text($data['supplier_name'] ?? null, 160), 'supplier_vat_number' => $vat($data['supplier_vat_number'] ?? null),
            'invoice_number' => $text($data['invoice_number'] ?? null, 60), 'invoice_date' => $date($data['invoice_date'] ?? null), 'due_date' => $date($data['due_date'] ?? null),
            'order_number' => $text($data['order_number'] ?? null, 60), 'bill_to_name' => $text($data['bill_to_name'] ?? null, 160),
            'bill_to_vat_number' => $vat($data['bill_to_vat_number'] ?? null),
            'subtotal_minor' => $money($data['subtotal'] ?? null), 'vat_minor' => $money($data['vat'] ?? null), 'total_minor' => $money($data['total'] ?? null),
        ], fn ($v) => $v !== null);
    }
}
