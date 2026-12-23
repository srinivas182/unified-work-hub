<?php

declare(strict_types=1);

require_once __DIR__.'/../Inbox/helpers.php';

use App\Modules\Billing\Notifications\QuoteNews;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Support\Ai\DocumentReader;
use App\Support\Mail\DocumentEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

final class InvoiceTestReader implements DocumentReader
{
    /** @var array<string, mixed> */
    public array $answer = [];

    public function available(): bool
    {
        return true;
    }

    public function read(string $system, string $prompt, string $mime, string $bytes, int $maxTokens = 2000): string
    {
        return json_encode($this->answer, JSON_THROW_ON_ERROR);
    }
}

const INVOICE_PDF = "%PDF-1.4\n%\xe2\xe3\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    $this->reader = new InvoiceTestReader;
    app()->instance(DocumentReader::class, $this->reader);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->finance = $this->ws->addMember('group_finance');
    $this->juloFinance = $this->ws->addMember('finance', 'Julocode');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->finance);
    foreach ([[$this->ekasi, '4123456789'], [$this->julo, '4555555555']] as [$c, $vat]) {
        api('PUT', 'billing/settings', ['company_id' => $c, 'vat_registered' => true, 'vat_number' => $vat])->assertOk();
    }
    $this->addresses = collect(api('GET', 'purchasing/supplier-invoices')->assertOk()->json('data.addresses'));
});

function invoiceAnswer(array $over = []): array
{
    return [...['is_invoice' => true, 'supplier_name' => 'Rectron', 'supplier_vat_number' => '4987654321', 'invoice_number' => 'INV-77812', 'invoice_date' => '2026-12-20',
        'due_date' => '2027-01-19', 'order_number' => null, 'bill_to_name' => 'Gatsheni', 'bill_to_vat_number' => null, 'subtotal' => 1000, 'vat' => 150, 'total' => 1150], ...$over];
}

function mailInvoice(object $t, ?string $company, array $o = []): void
{
    $to = $t->addresses->firstWhere('company_id', $company)['address'];
    fromEdge($to, mimeEmail([...['from' => 'Rectron Accounts <accounts@rectron.example>', 'to' => $to, 'subject' => 'Invoice INV-77812', 'text' => 'Please find our invoice attached.',
        'attachment' => ['INV-77812.pdf', INVOICE_PDF.'%'.($o['id'] ?? 'first')]], ...$o]))->assertStatus(202);
}

function onlyInvoice(): array
{
    $rows = api('GET', 'purchasing/supplier-invoices')->json('data.invoices');
    expect($rows)->toHaveCount(1);

    return api('GET', "purchasing/supplier-invoices/{$rows[0]['id']}")->json('data');
}

it('routes an invoice sent to the group to the company whose order it names, and puts confirmed VAT in the VAT summary', function (): void {
    Event::fake([SupplierInvoiceConfirmed::class]);
    actAs($this->ws, $this->juloFinance);
    $o = api('POST', 'purchasing/orders', ['company_id' => $this->julo])->json('data');
    api('PUT', "purchasing/orders/{$o['id']}", ['supplier' => ['name' => 'Rectron'], 'lines' => [['description' => 'Laptops', 'quantity_milli' => 1000, 'unit_price_minor' => 115000]]]);
    $sent = api('POST', "purchasing/orders/{$o['id']}/send", ['channel' => 'shared'])->assertOk()->json('data');
    api('POST', "purchasing/orders/{$o['id']}/receive", ['lines' => [['line_id' => $sent['lines'][0]['id'], 'quantity_milli' => 1000]]])->assertCreated();

    $this->reader->answer = invoiceAnswer(['order_number' => 'PO-0001']);
    mailInvoice($this, null);
    $i = onlyInvoice();
    expect($i)->toMatchArray(['status' => 'to_check', 'source' => 'email', 'company' => 'Julocode', 'routed_by' => 'order', 'invoice_number' => 'INV-77812',
        'subtotal_minor' => 100000, 'vat_minor' => 15000, 'total_minor' => 115000, 'invoice_date' => '2026-12-20'])
        ->and($i['order']['number'])->toBe('PO-0001')
        ->and($i['read_by_ai'])->toContain('invoice_number', 'total_minor')
        ->and($i['from'])->toMatchArray(['email' => 'accounts@rectron.example']);
    $this->get($i['file']['url'])->assertOk();

    $done = api('POST', "purchasing/supplier-invoices/{$i['id']}/confirm")->assertOk()->json('data');
    expect($done['status'])->toBe('confirmed')->and($done['supplier']['name'])->toBe('Rectron');
    Event::assertDispatched(SupplierInvoiceConfirmed::class, fn (SupplierInvoiceConfirmed $e): bool => $e->companyId === $this->julo && $e->vatMinor === 15000);
    api('PATCH', "purchasing/supplier-invoices/{$i['id']}", ['total_minor' => 1])->assertStatus(409);

    $vat = api('GET', "billing/vat-summary?company_id={$this->julo}&from=2026-12-01&to=2026-12-31")->assertOk()->json('data');
    expect($vat['input']['totals'])->toBe(['net_minor' => 100000, 'vat_minor' => 15000, 'total_minor' => 115000])
        ->and($vat['vat_to_pay_minor'])->toBe(-15000)
        ->and($vat['input']['documents'][0])->toMatchArray(['supplier' => 'Rectron', 'invoice_number' => 'INV-77812']);
});

it('routes by the VAT number it is billed to, else waits for a person to pick the company', function (): void {
    $this->reader->answer = invoiceAnswer(['bill_to_vat_number' => '4123456789']);
    mailInvoice($this, null);
    expect(onlyInvoice())->toMatchArray(['company' => 'Ekasi iT Solutions', 'routed_by' => 'vat_number']);

    $this->reader->answer = invoiceAnswer(['invoice_number' => 'INV-2', 'subtotal' => 100, 'vat' => 10, 'total' => 200]);
    mailInvoice($this, null, ['id' => 'second@rectron.example']);
    $rows = collect(api('GET', 'purchasing/supplier-invoices')->json('data.invoices'));
    $i = $rows->firstWhere('invoice_number', 'INV-2');
    expect($i['needs_company'])->toBeTrue();
    api('POST', "purchasing/supplier-invoices/{$i['id']}/confirm")->assertUnprocessable()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/needs-company');
    api('PATCH', "purchasing/supplier-invoices/{$i['id']}", ['company_id' => $this->ekasi])->assertOk()->assertJsonPath('data.routed_by', 'person');
    api('POST', "purchasing/supplier-invoices/{$i['id']}/confirm", ['reasons' => ['no_order' => 'x']])->assertUnprocessable()->assertJsonPath('errors.total_minor.0', 'The amount before VAT plus VAT should equal the total.');
    api('PATCH', "purchasing/supplier-invoices/{$i['id']}", ['total_minor' => 11000])->assertOk();
    api('POST', "purchasing/supplier-invoices/{$i['id']}/confirm", ['reasons' => ['no_order' => 'Monthly electrical callout']])->assertOk();

    // The same email again is kept once; a company's own address routes there.
    mailInvoice($this, null, ['id' => 'second@rectron.example']);
    $this->reader->answer = invoiceAnswer(['invoice_number' => 'INV-3']);
    mailInvoice($this, $this->julo, ['id' => 'third@rectron.example']);
    $rows = collect(api('GET', 'purchasing/supplier-invoices')->json('data.invoices'));
    expect($rows)->toHaveCount(3)->and($rows->firstWhere('invoice_number', 'INV-3')['company'])->toBe('Julocode');
    fromEdge('gatsheni.zzzzzzzzzzzz@'.config('uwh.inbox.inbound_domain'), mimeEmail())->assertNotFound();
});

it('asks the supplier a question and puts their emailed reply on the same invoice', function (): void {
    $this->reader->answer = invoiceAnswer(['bill_to_vat_number' => '4123456789']);
    mailInvoice($this, null);
    $i = onlyInvoice();
    api('POST', "purchasing/supplier-invoices/{$i['id']}/messages", ['body' => 'Which order is this for?'])->assertCreated();
    $sent = null;
    Mail::assertSent(DocumentEmail::class, function (DocumentEmail $m) use (&$sent, $i): bool {
        $sent = $m;

        return $m->hasTo('accounts@rectron.example') && str_contains($m->subjectLine, "[{$i['reference']}]") && $m->replyAddress === $this->addresses->firstWhere('company_id', $this->ekasi)['address'];
    });

    $to = $this->addresses->firstWhere('company_id', $this->ekasi)['address'];
    fromEdge($to, mimeEmail(['from' => 'accounts@rectron.example', 'to' => $to, 'subject' => 'Re: About invoice INV-77812', 'in_reply_to' => $sent->threadMessageId,
        'text' => "It's for PO-0003, sorry.\n\nOn Tue, 23 Dec 2026 Ekasi wrote:\n> Which order is this for?"]))->assertStatus(202);
    // A reply that only quotes the reference in the subject also finds it.
    fromEdge($to, mimeEmail(['from' => 'accounts@rectron.example', 'to' => $to, 'subject' => "Re: [{$i['reference']}] invoice", 'text' => 'Also: the delivery note is attached.']))->assertStatus(202);

    $messages = api('GET', "purchasing/supplier-invoices/{$i['id']}")->json('data.messages');
    expect(array_column($messages, 'from'))->toBe(['staff', 'supplier', 'supplier'])
        ->and($messages[1]['body'])->toBe("It's for PO-0003, sorry.");
    expect(api('GET', 'purchasing/supplier-invoices')->json('data.invoices'))->toHaveCount(1);
});

it('rejects an invoice with the reason emailed to the supplier', function (): void {
    $this->reader->answer = invoiceAnswer(['bill_to_vat_number' => '4123456789']);
    mailInvoice($this, null);
    $i = onlyInvoice();
    expect(api('POST', "purchasing/supplier-invoices/{$i['id']}/reject", ['reason' => 'Our VAT number is missing'])->assertOk()->json('data'))
        ->toMatchArray(['status' => 'rejected', 'rejected_reason' => 'Our VAT number is missing']);
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => str_contains((string) $m->message, 'Our VAT number is missing'));
    api('POST', "purchasing/supplier-invoices/{$i['id']}/confirm")->assertStatus(409);
});

it('takes an invoice from the supplier portal against an order', function (): void {
    $o = api('POST', 'purchasing/orders', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "purchasing/orders/{$o['id']}", ['supplier' => ['name' => 'Rectron'], 'lines' => [['description' => 'Laptops', 'quantity_milli' => 1000, 'unit_price_minor' => 115000]]]);
    api('POST', "purchasing/orders/{$o['id']}/send", ['channel' => 'email', 'to' => 'accounts@rectron.example'])->assertOk();
    $url = null;
    Mail::assertSent(DocumentEmail::class, function (DocumentEmail $m) use (&$url): bool {
        $url = $m->url;

        return $url !== null;
    });
    preg_match('#/s/([A-Za-z0-9]{48})#', (string) $url, $m);
    $this->reader->answer = invoiceAnswer();
    $page = $this->withHeader('Origin', $this->origin)->post('http://'.$this->ws->host()."/api/v1/supplier-links/{$m[1]}/orders/{$o['id']}/invoice",
        ['file' => UploadedFile::fake()->createWithContent('invoice.pdf', INVOICE_PDF)], ['Accept' => 'application/json'])->assertCreated()->json('data');
    expect($page['invoices'][0])->toMatchArray(['status' => 'to_check', 'invoice_number' => 'INV-77812']);
    expect(onlyInvoice())->toMatchArray(['source' => 'portal', 'company' => 'Ekasi iT Solutions', 'routed_by' => 'order'])->and(onlyInvoice()['order']['id'])->toBe($o['id']);
});

it('keeps supplier invoices to the people and companies allowed to check them', function (): void {
    $this->reader->answer = invoiceAnswer(['bill_to_vat_number' => '4123456789']);
    mailInvoice($this, null);
    $ekasiInvoice = onlyInvoice();
    $this->reader->answer = invoiceAnswer(['invoice_number' => 'X']);
    mailInvoice($this, null, ['id' => 'loose@rectron.example']);
    $loose = collect(api('GET', 'purchasing/supplier-invoices')->json('data.invoices'))->firstWhere('invoice_number', 'X');

    actAs($this->ws, $this->juloFinance);
    api('GET', "purchasing/supplier-invoices/{$ekasiInvoice['id']}")->assertNotFound();
    api('GET', "purchasing/supplier-invoices/{$loose['id']}")->assertOk(); // not routed yet: anyone who checks invoices can route it
    api('PATCH', "purchasing/supplier-invoices/{$loose['id']}", ['company_id' => $this->ekasi])->assertForbidden();
    expect(collect(api('GET', 'purchasing/supplier-invoices')->json('data.addresses'))->pluck('company')->all())->toBe(['Gatsheni Holdings (any company)', 'Julocode']);

    actAs($this->ws, $this->thabo);
    api('GET', 'purchasing/supplier-invoices')->assertForbidden();
    api('GET', "purchasing/supplier-invoices/{$loose['id']}")->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->addMember('group_finance'));
    $this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host()."/api/v1/purchasing/supplier-invoices/{$loose['id']}")->assertNotFound();
});

it('lets the client ask a question on a quote and get the answer by email', function (): void {
    $boss = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    actAs($this->ws, $boss);
    $q = api('POST', 'billing/quotes', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "billing/quotes/{$q['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'email' => 'thandi@clinic.example'],
        'lines' => [['kind' => 'item', 'description' => 'Wi-Fi', 'quantity_milli' => 1000, 'unit_price_minor' => 100000]]]);
    $url = api('POST', "billing/quotes/{$q['id']}/send", ['channel' => 'link'])->json('data.url');
    $token = substr($url, strrpos($url, '/q/') + 3);
    $asked = $this->withHeader('Origin', $this->origin)->postJson('http://'.$this->ws->host()."/api/v1/quote-links/{$token}/questions", ['name' => 'Thandi', 'body' => 'Does this include cabling?'])
        ->assertCreated()->json('data');
    expect($asked['messages'][0])->toMatchArray(['from' => 'client', 'author' => 'Thandi']);
    Notification::assertSentTo($boss, QuoteNews::class, fn (QuoteNews $n): bool => $n->kind === 'question');

    $answered = api('POST', "billing/quotes/{$q['id']}/answer", ['body' => 'Yes, cabling for both blocks.'])->assertCreated()->json('data');
    expect(array_column($answered['messages'], 'from'))->toBe(['client', 'staff']);
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->hasTo('thandi@clinic.example') && $m->message === 'Yes, cabling for both blocks.' && $m->buttonLabel === 'Open the quote');
});
