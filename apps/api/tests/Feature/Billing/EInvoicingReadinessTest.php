<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 45D (ADR-0130): getting ready for SARS e-invoicing while its rules
 * aren't final: how many recent invoices are already valid e-invoices, what
 * to fix, where SARS stands, and the ready ones as UBL XML in a zip.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'invoice_prefix' => 'EKA-INV',
        'credit_prefix' => 'EKA-CN', 'invoice_due_days' => 14, 'legal_name' => 'Ekasi iT Solutions (Pty) Ltd', 'registration_number' => '2019/123456/07',
        'address' => "12 Vilakazi Street\nOrlando West\nSoweto", 'email' => 'accounts@ekasi.example'])->assertOk();
});

function issuedInvoice(object $t, array $billTo): string
{
    $i = api('POST', 'billing/invoices', ['company_id' => $t->ekasi])->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => $billTo, 'lines' => [['kind' => 'item', 'description' => 'Cabling', 'quantity_milli' => 1000, 'unit_price_minor' => 45000]]])->assertOk();
    api('POST', "billing/invoices/{$i['id']}/issue")->assertOk();

    return $i['id'];
}

it('shows how ready recent invoices are, what to fix first, and where SARS stands', function (): void {
    issuedInvoice($this, ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road', 'reference' => 'PO-1']);
    issuedInvoice($this, ['name' => 'Soweto Pharmacy', 'address' => '2 Vilakazi Street', 'email' => 'ap@pharmacy.example']);
    issuedInvoice($this, ['name' => 'Dube Butchery', 'address' => '3 Dube Road']);
    issuedInvoice($this, ['name' => 'Kliptown Tyres', 'address' => '4 Union Road']);

    $r = api('GET', 'billing/e-invoicing', ['company_id' => $this->ekasi])->assertOk()->json('data');
    expect($r)->toMatchArray(['total' => 4, 'ready' => 2, 'percent' => 50, 'days' => 90])
        ->and($r['fixes'][0])->toMatchArray(['field' => 'buyer_reference', 'label' => 'The client’s order number or email', 'count' => 2])
        ->and($r['fixes'][0]['invoices'])->toHaveCount(2)
        ->and($r['sars'])->toMatchArray(['status' => 'not-final'])->and($r['sars']['summary'])->toContain('Not required yet');
});

it('exports the ready invoices as UBL XML in a zip, listing what was left out', function (): void {
    issuedInvoice($this, ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road', 'reference' => 'PO-1']);
    issuedInvoice($this, ['name' => 'Dube Butchery', 'address' => '3 Dube Road']);
    $res = api('GET', 'billing/e-invoicing/export?'.http_build_query(['company_id' => $this->ekasi, 'from' => now('Africa/Johannesburg')->subMonth()->toDateString(), 'to' => now('Africa/Johannesburg')->toDateString()]))->assertOk();
    expect($res->headers->get('X-Uwh-Exported'))->toBe('1')->and($res->headers->get('X-Uwh-Skipped'))->toBe('1');
    $file = $res->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    $zip->open($file);
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    expect($names)->toContain('Invoice EKA-INV0001.xml', 'Not ready.csv')
        ->and($zip->getFromName('Invoice EKA-INV0001.xml'))->toContain('urn:cen.eu:en16931:2017')
        ->and($zip->getFromName('Not ready.csv'))->toContain('EKA-INV0002');
    $zip->close();
});

it('keeps readiness to people who can see the company\'s invoices', function (): void {
    $other = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $other);
    api('GET', 'billing/e-invoicing', ['company_id' => $this->ekasi])->assertForbidden();
    api('GET', 'billing/e-invoicing/export?'.http_build_query(['company_id' => $this->ekasi, 'from' => '2026-01-01', 'to' => '2026-12-31']))->assertForbidden();

    $ws2 = Workspace::create('Other Group', ['Other Co']);
    $this->ws = $ws2;
    $this->origin = 'http://'.$ws2->host();
    actAs($ws2, $ws2->owner);
    api('GET', 'billing/e-invoicing', ['company_id' => $this->ekasi])->assertForbidden();
});
