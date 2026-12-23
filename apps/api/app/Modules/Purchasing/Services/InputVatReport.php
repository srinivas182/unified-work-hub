<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Contracts\InputVat;
use App\Modules\Purchasing\Models\SupplierInvoice;

final readonly class InputVatReport implements InputVat
{
    public function forPeriod(string $companyId, string $from, string $to): array
    {
        $rows = SupplierInvoice::query()->where(['company_id' => $companyId, 'status' => SupplierInvoice::CONFIRMED])
            ->whereBetween('invoice_date', [$from, $to])->orderBy('invoice_date')->get();
        $documents = array_values($rows->map(fn (SupplierInvoice $i): array => ['id' => $i->id, 'supplier' => $i->supplier_name, 'supplier_vat_number' => $i->supplier_vat_number,
            'invoice_number' => $i->invoice_number, 'invoice_date' => (string) $i->invoice_date?->toDateString(), 'net_minor' => $i->subtotal_minor,
            'vat_minor' => $i->vat_minor, 'total_minor' => $i->total_minor])->all());

        return ['totals' => ['net_minor' => array_sum(array_column($documents, 'net_minor')), 'vat_minor' => array_sum(array_column($documents, 'vat_minor')),
            'total_minor' => array_sum(array_column($documents, 'total_minor'))], 'documents' => $documents];
    }
}
