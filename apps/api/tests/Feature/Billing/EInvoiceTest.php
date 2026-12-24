<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 32D (ADR-0089): invoices as EN 16931 / Peppol BIS Billing 3.0 UBL,
 * with a plain checklist of what's missing.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV',
        'credit_prefix' => 'EKA-CN', 'invoice_due_days' => 14, 'legal_name' => 'Ekasi iT Solutions (Pty) Ltd', 'registration_number' => '2019/123456/07',
        'address' => "12 Vilakazi Street\nOrlando West\nSoweto", 'email' => 'accounts@ekasi.example'])->assertOk();
});

function einvoiceDraft(object $t, array $billTo): array
{
    $i = api('POST', 'billing/invoices', ['company_id' => $t->ekasi])->assertCreated()->json('data');

    return api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => $billTo, 'lines' => [
        ['kind' => 'item', 'description' => 'Cabling per point', 'quantity_milli' => 24000, 'unit' => 'each', 'unit_price_minor' => 45000],
        ['kind' => 'item', 'description' => 'Labour', 'quantity_milli' => 6500, 'unit' => 'hours', 'unit_price_minor' => 55000],
    ]])->assertOk()->json('data');
}

it('says plainly what an invoice still needs, then downloads it as a Peppol UBL invoice', function (): void {
    $draft = einvoiceDraft($this, ['name' => 'Orlando Clinic & Pharmacy <Pty>', 'address' => '1 Mahalefele Road, Dube', 'vat_number' => '4987654321']);
    $fields = array_column(api('GET', "billing/invoices/{$draft['id']}/e-invoice")->assertOk()->assertJsonPath('data.ready', false)->json('data.missing'), 'field');
    expect($fields)->toBe(['status', 'buyer_reference']);
    api('PUT', "billing/invoices/{$draft['id']}", ['bill_to' => ['name' => 'Orlando Clinic & Pharmacy <Pty>', 'address' => '1 Mahalefele Road, Dube', 'vat_number' => '4987654321', 'reference' => 'PO-5521']])->assertOk();
    api('GET', "billing/invoices/{$draft['id']}/e-invoice.xml")->assertUnprocessable()->assertJsonPath('title', 'Not ready as an e-invoice');
    api('POST', "billing/invoices/{$draft['id']}/issue")->assertOk();
    api('GET', "billing/invoices/{$draft['id']}/e-invoice")->assertJsonPath('data.ready', true)->assertJsonPath('data.missing', []);

    $res = api('GET', "billing/invoices/{$draft['id']}/e-invoice.xml")->assertOk();
    expect($res->headers->get('Content-Type'))->toContain('application/xml')->and($res->headers->get('Content-Disposition'))->toContain('Invoice EKA-INV0001.xml');
    $doc = new DOMDocument;
    expect($doc->loadXML((string) $res->getContent()))->toBeTrue(); // escaping kept it well-formed
    $x = new DOMXPath($doc);
    $x->registerNamespace('u', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
    $x->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
    $x->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
    $v = fn (string $q): string => (string) $x->evaluate("string({$q})");
    expect($v('/u:Invoice/cbc:CustomizationID'))->toBe('urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0')
        ->and($v('/u:Invoice/cbc:ProfileID'))->toBe('urn:fdc:peppol.eu:2017:poacc:billing:01:1.0')
        ->and($v('/u:Invoice/cbc:ID'))->toBe('EKA-INV0001')
        ->and($v('/u:Invoice/cbc:InvoiceTypeCode'))->toBe('380')
        ->and($v('/u:Invoice/cbc:DocumentCurrencyCode'))->toBe('ZAR')
        ->and($v('/u:Invoice/cbc:BuyerReference'))->toBe('PO-5521')
        ->and($v('//cac:AccountingSupplierParty//cac:PartyTaxScheme/cbc:CompanyID'))->toBe('ZA4123456789')
        ->and($v('//cac:AccountingSupplierParty//cac:PartyLegalEntity/cbc:CompanyID'))->toBe('2019/123456/07')
        ->and($v('//cac:AccountingSupplierParty//cbc:EndpointID'))->toBe('accounts@ekasi.example')
        ->and($v('//cac:AccountingCustomerParty//cac:PartyName/cbc:Name'))->toBe('Orlando Clinic & Pharmacy <Pty>')
        ->and($v('//cac:AccountingCustomerParty//cac:Country/cbc:IdentificationCode'))->toBe('ZA')
        ->and($v('//cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:ID'))->toBe('S')
        ->and($v('//cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent'))->toBe('15')
        ->and($v('//cac:InvoiceLine[2]/cbc:InvoicedQuantity/@unitCode'))->toBe('HUR')
        ->and($v('//cac:InvoiceLine[1]/cbc:InvoicedQuantity/@unitCode'))->toBe('C62');
    // The standard's sums: lines add up to the total before VAT; before VAT plus VAT is the total (BR-CO-10, BR-CO-15).
    $lineSum = array_sum(array_map(fn (DOMNode $n): float => (float) $n->nodeValue, iterator_to_array($x->query('//cac:InvoiceLine/cbc:LineExtensionAmount'))));
    $net = (float) $v('//cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount');
    expect(round($lineSum, 2))->toBe(round((float) $v('//cac:LegalMonetaryTotal/cbc:LineExtensionAmount'), 2))
        ->and(round($net + (float) $v('/u:Invoice/cac:TaxTotal/cbc:TaxAmount'), 2))->toBe(round((float) $v('//cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount'), 2))
        ->and($v('//cac:LegalMonetaryTotal/cbc:PayableAmount'))->toBe('16531.25');
});

it('makes a credit note a UBL CreditNote that points at the invoice it credits', function (): void {
    $inv = einvoiceDraft($this, ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road', 'email' => 'accounts@orlando.example']);
    api('POST', "billing/invoices/{$inv['id']}/issue")->assertOk();
    $cn = api('POST', "billing/invoices/{$inv['id']}/credit")->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$cn['id']}", ['credit_reason' => 'Two points not installed', 'lines' => [['kind' => 'item', 'description' => 'Cabling per point', 'quantity_milli' => 2000, 'unit_price_minor' => 45000]]]);
    api('POST', "billing/invoices/{$cn['id']}/issue")->assertOk();
    $doc = new DOMDocument;
    $doc->loadXML((string) api('GET', "billing/invoices/{$cn['id']}/e-invoice.xml")->assertOk()->getContent());
    $x = new DOMXPath($doc);
    $x->registerNamespace('c', 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2');
    $x->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
    $x->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
    expect((string) $x->evaluate('string(/c:CreditNote/cbc:CreditNoteTypeCode)'))->toBe('381')
        ->and((string) $x->evaluate('string(//cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID)'))->toBe('EKA-INV0001')
        ->and((string) $x->evaluate('string(/c:CreditNote/cbc:Note)'))->toBe('Two points not installed')
        ->and($x->query('//cac:CreditNoteLine')->length)->toBe(1);
});

it('keeps e-invoices to people who can see the invoice', function (): void {
    $inv = einvoiceDraft($this, ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road', 'email' => 'a@b.example']);
    api('POST', "billing/invoices/{$inv['id']}/issue")->assertOk();
    $other = Workspace::create('Other Group');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "billing/invoices/{$inv['id']}/e-invoice")->assertNotFound();
    api('GET', "billing/invoices/{$inv['id']}/e-invoice.xml")->assertNotFound();
});
