<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Billing\Contracts\BusinessDirectory;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Support\Documents\PaperPdf;

/** A purchase order as a PDF, in the same layout as the company's quotes and invoices. */
final readonly class OrderPdf
{
    public function __construct(private BusinessDirectory $business, private Organisations $organisations) {}

    public function render(PurchaseOrder $o): string
    {
        $brand = $this->organisations->mailBrand($o->company_id);
        $lines = array_values(PurchaseOrderLine::query()->where('order_id', $o->id)->orderBy('position')->get()->map(fn (PurchaseOrderLine $l): array => [
            'kind' => 'item', 'description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit, 'unit_price_minor' => $l->unit_price_minor,
            'discount_bp' => 0, 'vat_code' => $l->vat_code, 'vat_rate_bp' => $l->vat_rate_bp, 'net_minor' => $l->net_minor, 'total_minor' => $l->total_minor,
            'note' => null, 'muted' => false,
        ])->all());
        $supplier = $o->supplier;

        return PaperPdf::render([
            'title' => 'PURCHASE ORDER', 'number' => $o->number,
            'dates' => array_filter(['Date' => ($o->sent_at ?? $o->created_at)->setTimezone('Africa/Johannesburg')->format('j M Y'), 'Deliver by' => $o->expected_on?->format('j M Y')]),
            'to_label' => 'Supplier', 'bill_to' => ['name' => $supplier['name'] ?? null, 'address' => $supplier['address'] ?? null, 'email' => $supplier['email'] ?? null,
                'vat_number' => $supplier['vat_number'] ?? null],
            'about' => $o->title, 'registered' => $o->vat_registered, 'inclusive' => $o->prices_include_vat, 'lines' => $lines,
            'totals' => [$o->subtotal_minor, $o->vat_minor, $o->total_minor],
            'notice' => 'Please put '.$o->number.' on your delivery note and invoice.', 'notes' => $o->notes, 'terms' => $o->terms,
            'extra' => $o->deliver_to !== null ? ['Deliver to', $o->deliver_to] : null,
        ], $this->business->details($o->company_id)->forPaper(), ['name' => $brand->name, 'color' => $brand->toView()['color']]);
    }
}
