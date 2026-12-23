<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Models\QuoteLine;
use App\Modules\Billing\Models\Settings;
use App\Support\Documents\PaperPdf;
use Illuminate\Support\Carbon;

/**
 * Quotes, invoices and credit notes as PDFs (Sprints 22B–22C), laid out like
 * the page in the app. Everything typed is escaped; the PDF engine fetches
 * nothing remote and runs no scripts.
 *
 * @phpstan-import-type Paper from PaperPdf
 */
final class DocumentPdf
{
    /** @param array{name: string, color: string} $brand */
    public function quote(Quote $q, Settings $s, array $brand): string
    {
        $answer = null;
        if ($q->status === Quote::ACCEPTED && $q->answered_at !== null) {
            $answer = 'Accepted by '.$q->answered_by.' on '.$q->answered_at->setTimezone('Africa/Johannesburg')->format('j M Y, H:i')
                .($q->answered_via === 'whatsapp' ? ' on WhatsApp' : ' online').'.';
        }

        return $this->render([
            'title' => 'QUOTE', 'number' => $q->number, 'dates' => array_filter(['Date' => self::date($q->issued_on), 'Valid until' => self::date($q->valid_until)]),
            'to_label' => 'Quote for', 'bill_to' => $q->bill_to, 'about' => $q->title, 'registered' => $q->vat_registered, 'inclusive' => $q->prices_include_vat,
            'lines' => array_values(QuoteLine::query()->where('quote_id', $q->id)->orderBy('position')->get()->map(fn (QuoteLine $l): array => [
                'kind' => $l->kind, 'description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit, 'unit_price_minor' => $l->unit_price_minor,
                'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code, 'vat_rate_bp' => $l->vat_rate_bp, 'net_minor' => $l->net_minor, 'total_minor' => $l->total_minor,
                'note' => $l->optional ? ($l->selected ? 'optional, chosen' : 'optional, not included') : null, 'muted' => $l->optional && ! $l->selected,
            ])->all()),
            'totals' => [$q->subtotal_minor, $q->vat_minor, $q->total_minor], 'notice' => $answer, 'notes' => $q->notes, 'terms' => $q->terms, 'extra' => null,
        ], $s, $brand);
    }

    /** @param array{name: string, color: string} $brand */
    public function invoice(Invoice $i, Settings $s, array $brand, ?string $creditedNumber): string
    {
        $credit = $i->kind === Invoice::CREDIT_NOTE;

        return $this->render([
            'title' => $credit ? 'CREDIT NOTE' : ($i->vat_registered ? 'TAX INVOICE' : 'INVOICE'), 'number' => $i->number ?? 'DRAFT',
            'dates' => array_filter(['Date' => self::date($i->issued_on), 'Due' => $credit ? null : self::date($i->due_on), 'For invoice' => $creditedNumber]),
            'to_label' => $credit ? 'Credit to' : 'Bill to', 'bill_to' => $i->bill_to, 'about' => $i->title, 'registered' => $i->vat_registered, 'inclusive' => $i->prices_include_vat,
            'lines' => array_values(InvoiceLine::query()->where('invoice_id', $i->id)->orderBy('position')->get()->map(fn (InvoiceLine $l): array => [
                'kind' => $l->kind, 'description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit, 'unit_price_minor' => $l->unit_price_minor,
                'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code, 'vat_rate_bp' => $l->vat_rate_bp, 'net_minor' => $l->net_minor, 'total_minor' => $l->total_minor,
                'note' => null, 'muted' => false,
            ])->all()),
            'totals' => [$i->subtotal_minor, $i->vat_minor, $i->total_minor],
            'notice' => $credit && $i->credit_reason !== null ? 'Reason: '.$i->credit_reason : null,
            'notes' => $i->notes, 'terms' => $i->terms, 'extra' => ! $credit && $s->bank_details !== null ? ['How to pay', $s->bank_details."\nReference: ".($i->number ?? '')] : null,
        ], $s, $brand);
    }

    /**
     * @param  Paper  $v
     * @param  array{name: string, color: string}  $brand
     */
    private function render(array $v, Settings $s, array $brand): string
    {
        return PaperPdf::render($v, ['name' => $s->legal_name ?? $brand['name'], 'address' => $s->address, 'vat_number' => $s->vat_number,
            'registration_number' => $s->registration_number, 'email' => $s->email, 'phone' => $s->phone], $brand);
    }

    private static function date(?Carbon $d): ?string
    {
        return $d?->format('j M Y');
    }
}
