<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

use App\Modules\Hq\Models\BillingAccount;
use App\Modules\Hq\Models\HqInvoice;
use App\Modules\Hq\Services\PlatformSettings;
use App\Support\Documents\PaperPdf;
use App\Support\Money\Vat;

/**
 * Our invoice to a customer as a PDF (Sprint 29C). A tax invoice when we're
 * VAT-registered: our name, address and VAT number, the customer's name,
 * address and VAT number, a sequential number, the date, the lines, VAT at
 * 15% and the total, as SARS asks.
 */
final readonly class InvoicePdf
{
    public function __construct(private PlatformSettings $settings) {}

    public function render(HqInvoice $invoice, BillingAccount $account): string
    {
        $vatNumber = $this->settings->value('billing.seller_vat_number');
        $registered = $vatNumber !== '';
        $rate = $registered ? Vat::standardRate() : 0;
        $lines = array_map(static fn (array $l): array => [
            'kind' => 'item', 'description' => $l['description'], 'quantity_milli' => $l['quantity'] * 1000, 'unit' => null, 'unit_price_minor' => $l['unit_minor'],
            'discount_bp' => 0, 'vat_code' => $registered ? 'standard' : 'exempt', 'vat_rate_bp' => $rate, 'net_minor' => $l['amount_minor'],
            'total_minor' => $l['amount_minor'] + ($registered ? Prices::vat($l['amount_minor']) : 0), 'note' => null, 'muted' => false,
        ], $invoice->lines);

        return PaperPdf::render([
            'title' => $registered ? 'Tax invoice' : 'Invoice',
            'number' => $invoice->number,
            'dates' => ['Date' => $invoice->created_at->setTimezone(Billing::TZ)->format('j M Y'), 'Period' => $invoice->period_start->format('j M Y').' to '.$invoice->period_end->format('j M Y')],
            'to_label' => 'Bill to',
            'bill_to' => ['name' => $account->billing_name, 'address' => $account->address, 'email' => $account->email, 'vat_number' => $account->vat_number],
            'about' => 'Unified Work Hub',
            'registered' => $registered,
            'inclusive' => false,
            'lines' => array_values($lines),
            'totals' => [$invoice->subtotal_minor, $invoice->vat_minor, $invoice->total_minor],
            'notice' => $invoice->status === 'paid' ? 'Paid'.($invoice->paid_at !== null ? ' on '.$invoice->paid_at->setTimezone(Billing::TZ)->format('j M Y') : '').'. Thank you.' : null,
            'notes' => null,
            'terms' => 'Charged monthly to the card or debit order on file. Change or stop your package any time under Settings, then Your package.',
            'extra' => null,
        ], [
            'name' => $this->settings->value('billing.seller_name'),
            'address' => $this->settings->value('billing.seller_address') !== '' ? $this->settings->value('billing.seller_address') : null,
            'vat_number' => $registered ? $vatNumber : null,
            'registration_number' => null, 'email' => null, 'phone' => null,
        ], ['name' => 'Unified Work Hub', 'color' => '#0F766E']);
    }
}
