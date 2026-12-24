<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Support\Http\ProblemException;

/**
 * Invoices and credit notes as structured e-invoices: UBL 2.1 following the
 * European standard EN 16931 and Peppol BIS Billing 3.0 (Sprint 32D, ADR-0089).
 *
 * South Africa has no mandate yet: SARS's VAT Modernisation consultation
 * (August 2026) proposes a Peppol-based model. Each invoice can already be
 * downloaded in that structure, and a plain checklist says what is missing
 * before it would pass the standard's main rules.
 *
 * @phpstan-type Missing array{field: string, fix: string}
 */
final readonly class EInvoices
{
    public const CUSTOMIZATION = 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0';

    public const PROFILE = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

    /** EN 16931 VAT category codes for our VAT codes. */
    private const CATEGORY = ['standard' => 'S', 'zero' => 'Z', 'exempt' => 'E', 'none' => 'O'];

    public function __construct(private Invoices $invoices, private BusinessLookup $business) {}

    /**
     * What an invoice still needs before it is a valid e-invoice.
     *
     * @return list<Missing>
     */
    public function missing(Invoice $invoice): array
    {
        $seller = $this->business->details($invoice->company_id);
        $out = [];
        $add = static function (string $field, string $fix) use (&$out): void {
            $out[] = ['field' => $field, 'fix' => $fix];
        };
        if ($invoice->status !== 'issued' || $invoice->number === null) {
            $add('status', 'Issue the invoice first; drafts aren’t e-invoices.');
        }
        if ($seller->vatRegistered && ($seller->vatNumber === null || $seller->vatNumber === '')) {
            $add('seller_vat', 'Add your VAT number in Settings → Quotes and invoices.');
        }
        if (! $seller->vatRegistered && ($seller->registrationNumber === null || $seller->registrationNumber === '')) {
            $add('seller_id', 'Add your company registration number in Settings → Quotes and invoices, so the client’s system knows who you are.');
        }
        if (trim((string) ($seller->address ?? '')) === '') {
            $add('seller_address', 'Add your business address in Settings → Quotes and invoices.');
        }
        if (trim((string) ($invoice->bill_to['name'] ?? '')) === '') {
            $add('buyer_name', 'Add the client’s name to the invoice.');
        }
        if (trim((string) ($invoice->bill_to['reference'] ?? '')) === '' && trim((string) ($invoice->bill_to['email'] ?? '')) === '') {
            $add('buyer_reference', 'Add the client’s order number or reference, or their email, so their system can route the invoice.');
        }
        if ($invoice->kind === Invoice::CREDIT_NOTE && $invoice->credited_invoice_id === null) {
            $add('credited_invoice', 'Say which invoice this credit note is for.');
        }

        return $out;
    }

    /** The invoice as UBL XML; refused while something required is missing. */
    public function xml(Invoice $invoice): string
    {
        $missing = $this->missing($invoice);
        if ($missing !== []) {
            throw new ProblemException(422, 'e-invoice-incomplete', 'Not ready as an e-invoice', $missing[0]['fix']);
        }
        $seller = $this->business->details($invoice->company_id);
        $credit = $invoice->kind === Invoice::CREDIT_NOTE;
        $root = $credit ? 'CreditNote' : 'Invoice';
        $lines = InvoiceLine::query()->where('invoice_id', $invoice->id)->where('kind', 'item')->orderBy('position')->get();
        $credited = $credit ? Invoice::query()->whereKey($invoice->credited_invoice_id)->first(['number', 'issued_on']) : null;
        $cur = $invoice->currency;
        $amt = static fn (int $minor): string => number_format($minor / 100, 2, '.', '');

        $w = new \XMLWriter;
        $w->openMemory();
        $w->setIndent(true);
        $w->startDocument('1.0', 'UTF-8');
        $w->startElement($root);
        $w->writeAttribute('xmlns', "urn:oasis:names:specification:ubl:schema:xsd:{$root}-2");
        $w->writeAttribute('xmlns:cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $w->writeAttribute('xmlns:cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $el = static function (string $name, string $value, array $attrs = []) use ($w): void {
            $w->startElement($name);
            foreach ($attrs as $k => $v) {
                $w->writeAttribute((string) $k, (string) $v);
            }
            $w->text($value);
            $w->endElement();
        };
        $el('cbc:CustomizationID', self::CUSTOMIZATION);
        $el('cbc:ProfileID', self::PROFILE);
        $el('cbc:ID', (string) $invoice->number);
        $el('cbc:IssueDate', $invoice->issued_on->toDateString());
        if (! $credit && $invoice->due_on !== null) {
            $el('cbc:DueDate', $invoice->due_on->toDateString());
        }
        $el($credit ? 'cbc:CreditNoteTypeCode' : 'cbc:InvoiceTypeCode', $credit ? '381' : '380');
        if (($invoice->notes ?? '') !== '' || ($credit && ($invoice->credit_reason ?? '') !== '')) {
            $el('cbc:Note', $credit ? (string) $invoice->credit_reason : (string) $invoice->notes);
        }
        $el('cbc:DocumentCurrencyCode', $cur);
        $el('cbc:BuyerReference', (string) ($invoice->bill_to['reference'] ?? $invoice->bill_to['email'] ?? ''));
        if ($credited !== null) {
            $w->startElement('cac:BillingReference');
            $w->startElement('cac:InvoiceDocumentReference');
            $el('cbc:ID', (string) $credited->number);
            $el('cbc:IssueDate', $credited->issued_on->toDateString());
            $w->endElement();
            $w->endElement();
        }

        // Seller (BG-4)
        $w->startElement('cac:AccountingSupplierParty');
        $w->startElement('cac:Party');
        if ($seller->email !== null && $seller->email !== '') {
            $el('cbc:EndpointID', $seller->email, ['schemeID' => 'EM']);
        }
        self::party($w, $el, $seller->name, $seller->address, $seller->vatRegistered ? $seller->vatNumber : null, $seller->registrationNumber);
        $w->endElement();
        $w->endElement();

        // Buyer (BG-7)
        $w->startElement('cac:AccountingCustomerParty');
        $w->startElement('cac:Party');
        if (($invoice->bill_to['email'] ?? '') !== '') {
            $el('cbc:EndpointID', (string) $invoice->bill_to['email'], ['schemeID' => 'EM']);
        }
        self::party($w, $el, (string) $invoice->bill_to['name'], $invoice->bill_to['address'] ?? null, $invoice->bill_to['vat_number'] ?? null, null);
        $w->endElement();
        $w->endElement();

        if (! $credit) {
            $w->startElement('cac:PaymentMeans');
            $el('cbc:PaymentMeansCode', '30'); // credit transfer (EFT)
            $el('cbc:PaymentID', (string) $invoice->number);
            $w->endElement();
        }

        // VAT breakdown (BG-23), one per category and rate.
        $groups = [];
        foreach ($lines as $l) {
            $cat = self::CATEGORY[$l->vat_code] ?? 'S';
            $key = $cat.'|'.$l->vat_rate_bp;
            $groups[$key] ??= ['cat' => $cat, 'rate' => $l->vat_rate_bp, 'net' => 0, 'vat' => 0];
            $groups[$key]['net'] += $l->net_minor;
            $groups[$key]['vat'] += $l->vat_minor;
        }
        $vatTotal = (int) $invoice->vat_minor;
        $w->startElement('cac:TaxTotal');
        $el('cbc:TaxAmount', $amt($vatTotal), ['currencyID' => $cur]);
        foreach ($groups as $g) {
            $w->startElement('cac:TaxSubtotal');
            $el('cbc:TaxableAmount', $amt($g['net']), ['currencyID' => $cur]);
            $el('cbc:TaxAmount', $amt($g['vat']), ['currencyID' => $cur]);
            self::category($w, $el, $g['cat'], $g['rate']);
            $w->endElement();
        }
        $w->endElement();

        $net = (int) $invoice->subtotal_minor;
        $w->startElement('cac:LegalMonetaryTotal');
        $el('cbc:LineExtensionAmount', $amt($net), ['currencyID' => $cur]);
        $el('cbc:TaxExclusiveAmount', $amt($net), ['currencyID' => $cur]);
        $el('cbc:TaxInclusiveAmount', $amt((int) $invoice->total_minor), ['currencyID' => $cur]);
        $el('cbc:PayableAmount', $amt((int) $invoice->total_minor), ['currencyID' => $cur]);
        $w->endElement();

        foreach ($lines->values() as $i => $l) {
            $w->startElement($credit ? 'cac:CreditNoteLine' : 'cac:InvoiceLine');
            $el('cbc:ID', (string) ($i + 1));
            $el($credit ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity', rtrim(rtrim(number_format($l->quantity_milli / 1000, 3, '.', ''), '0'), '.'), ['unitCode' => self::unitCode($l->unit)]);
            $el('cbc:LineExtensionAmount', $amt($l->net_minor), ['currencyID' => $cur]);
            $w->startElement('cac:Item');
            $el('cbc:Name', mb_substr($l->description, 0, 200));
            $w->startElement('cac:ClassifiedTaxCategory');
            $cat = self::CATEGORY[$l->vat_code] ?? 'S';
            $el('cbc:ID', $cat);
            if ($cat !== 'O') {
                $el('cbc:Percent', self::percent($l->vat_rate_bp));
            }
            $w->startElement('cac:TaxScheme');
            $el('cbc:ID', 'VAT');
            $w->endElement();
            $w->endElement();
            $w->endElement();
            $w->startElement('cac:Price');
            $priceNet = $l->quantity_milli > 0 ? intdiv($l->net_minor * 1000, $l->quantity_milli) : 0;
            $el('cbc:PriceAmount', $amt($priceNet), ['currencyID' => $cur]);
            $w->endElement();
            $w->endElement();
        }

        $w->endElement();
        $w->endDocument();

        return $w->outputMemory();
    }

    /** @param \Closure(string, string, array<string, string>=): void $el */
    private static function party(\XMLWriter $w, \Closure $el, string $name, ?string $address, ?string $vat, ?string $registration): void
    {
        $w->startElement('cac:PartyName');
        $el('cbc:Name', $name);
        $w->endElement();
        $w->startElement('cac:PostalAddress');
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n|,/', (string) $address) ?: [])));
        if (isset($lines[0])) {
            $el('cbc:StreetName', $lines[0]);
        }
        if (isset($lines[1])) {
            $el('cbc:CityName', $lines[count($lines) - 1]);
        }
        $w->startElement('cac:Country');
        $el('cbc:IdentificationCode', 'ZA');
        $w->endElement();
        $w->endElement();
        if ($vat !== null && $vat !== '') {
            $w->startElement('cac:PartyTaxScheme');
            $el('cbc:CompanyID', 'ZA'.$vat);
            $w->startElement('cac:TaxScheme');
            $el('cbc:ID', 'VAT');
            $w->endElement();
            $w->endElement();
        }
        $w->startElement('cac:PartyLegalEntity');
        $el('cbc:RegistrationName', $name);
        if ($registration !== null && $registration !== '') {
            $el('cbc:CompanyID', $registration);
        }
        $w->endElement();
    }

    /** @param \Closure(string, string, array<string, string>=): void $el */
    private static function category(\XMLWriter $w, \Closure $el, string $cat, int $rateBp): void
    {
        $w->startElement('cac:TaxCategory');
        $el('cbc:ID', $cat);
        if ($cat !== 'O') {
            $el('cbc:Percent', self::percent($rateBp));
        }
        if ($cat === 'E') {
            $el('cbc:TaxExemptionReason', 'Exempt supply (VAT Act section 12)');
        } elseif ($cat === 'O') {
            $el('cbc:TaxExemptionReason', 'Not subject to VAT: the seller is not registered for VAT');
        }
        $w->startElement('cac:TaxScheme');
        $el('cbc:ID', 'VAT');
        $w->endElement();
        $w->endElement();
    }

    private static function percent(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.');
    }

    /** UN/ECE Recommendation 20 unit codes for the units people type. */
    private static function unitCode(?string $unit): string
    {
        return match (mb_strtolower(trim((string) $unit))) {
            'hour', 'hours', 'hr', 'hrs', 'h' => 'HUR',
            'day', 'days' => 'DAY',
            'm', 'metre', 'metres', 'meter', 'meters' => 'MTR',
            'm2', 'm²', 'square metre', 'sqm' => 'MTK',
            'kg', 'kilogram', 'kilograms' => 'KGM',
            'l', 'litre', 'litres', 'liter' => 'LTR',
            'month', 'months' => 'MON',
            default => 'C62', // one (each)
        };
    }

    /** Find an invoice the person may see. */
    public function find(string $id): Invoice
    {
        return $this->invoices->find($id);
    }
}
