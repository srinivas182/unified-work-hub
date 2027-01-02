<?php

declare(strict_types=1);

require_once __DIR__.'/../Inbox/helpers.php';

use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Services\InvoiceChecks;
use App\Support\Ai\DocumentReader;
use App\Support\Mail\DocumentEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

final class ProtectionTestReader implements DocumentReader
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

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    $this->reader = new ProtectionTestReader;
    app()->instance(DocumentReader::class, $this->reader);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->nomsa = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    actAs($this->ws, $this->nomsa);
    $this->supplier = api('POST', 'purchasing/suppliers', ['name' => 'Rectron', 'email' => 'accounts@rectron.example', 'phone' => '011 203 1000',
        'vat_number' => '4987654321', 'company_ids' => [$this->ekasi]])->assertCreated()->json('data');
});

function bank(array $over = []): array
{
    return [...['bank' => 'FNB', 'account_holder' => 'Rectron (Pty) Ltd', 'account_number' => '6281 0099 1234', 'branch_code' => '250655', 'account_type' => 'cheque'], ...$over];
}

/** Sends a supplier invoice (PDF) to the company's address with what the AI should read. */
function invoiceIn(object $t, array $read, string $file): array
{
    $t->reader->answer = [...['is_invoice' => true, 'supplier_name' => 'Rectron', 'supplier_vat_number' => '4987654321', 'invoice_number' => 'INV-77812', 'invoice_date' => '2026-12-20',
        'subtotal' => 1000, 'vat' => 150, 'total' => 1150], ...$read];
    $list = api('GET', 'purchasing/supplier-invoices')->json('data');
    $before = collect($list['invoices'])->pluck('id')->all();
    $to = collect($list['addresses'])->firstWhere('company_id', $t->ekasi)['address'];
    fromEdge($to, mimeEmail(['from' => 'accounts@rectron.example', 'to' => $to, 'subject' => 'Invoice', 'id' => $file.'@rectron.example',
        'attachment' => ["{$file}.pdf", "%PDF-1.4\n%{$file}\n%%EOF"]]))->assertStatus(202);

    // The one that just arrived (several can arrive in the same second, so not by time).
    $new = collect(api('GET', 'purchasing/supplier-invoices')->json('data.invoices'))->first(fn (array $i): bool => ! in_array($i['id'], $before, true));

    return api('GET', 'purchasing/supplier-invoices/'.$new['id'])->json('data');
}

it('needs a second person to phone the supplier on the number on file before new bank details count', function (): void {
    $after = api('POST', "purchasing/suppliers/{$this->supplier['id']}/bank", bank())->assertCreated()->json('data');
    expect($after['current'])->toBeNull()
        ->and($after['pending'])->toMatchArray(['status' => 'pending', 'account_ending' => '1234', 'number_to_phone' => '011 203 1000', 'asked_by_me' => true])
        ->and($after['pending'])->not->toHaveKey('account_number');
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->hasTo('accounts@rectron.example') && str_contains($m->lines[0], 'ending 1234') && str_contains($m->lines[0], 'phone us'));
    $this->assertDatabaseMissing('purchasing_supplier_bank_accounts', ['account_last4' => '1234', 'account_number' => '628100991234']);

    // Whoever asked can't confirm it; someone else must, after phoning.
    api('POST', "purchasing/bank-accounts/{$after['pending']['id']}/verify", ['phoned' => true])->assertForbidden();
    actAs($this->ws, $this->sipho);
    api('POST', "purchasing/bank-accounts/{$after['pending']['id']}/verify", ['phoned' => false])->assertUnprocessable();
    $done = api('POST', "purchasing/bank-accounts/{$after['pending']['id']}/verify", ['phoned' => true, 'note' => 'Spoke to Pieter in accounts'])->assertOk()->json('data');
    expect($done['current'])->toMatchArray(['status' => 'verified', 'account_ending' => '1234', 'note' => 'Spoke to Pieter in accounts'])->and($done['pending'])->toBeNull();
    api('POST', "purchasing/bank-accounts/{$after['pending']['id']}/verify", ['phoned' => true])->assertStatus(409);
});

it('takes a bank change from the supplier portal only with the bank’s letter, holds payment and tells the contact on file', function (): void {
    $o = api('POST', 'purchasing/orders', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "purchasing/orders/{$o['id']}", ['supplier_id' => $this->supplier['id'], 'lines' => [['description' => 'Laptop', 'quantity_milli' => 1000, 'unit_price_minor' => 115000]]]);
    api('POST', "purchasing/orders/{$o['id']}/send", ['channel' => 'email', 'to' => 'accounts@rectron.example'])->assertOk();
    $url = null;
    Mail::assertSent(DocumentEmail::class, function (DocumentEmail $m) use (&$url): bool {
        $url = $m->url;

        return $url !== null;
    });
    preg_match('#/s/([A-Za-z0-9]{48})#', (string) $url, $m);
    $portal = 'http://'.$this->ws->host()."/api/v1/supplier-links/{$m[1]}";
    $this->withHeader('Origin', $this->origin)->post("{$portal}/bank", bank(['name' => 'Pieter']), ['Accept' => 'application/json'])->assertUnprocessable();
    $home = $this->withHeader('Origin', $this->origin)->post("{$portal}/bank", bank(['name' => 'Pieter', 'account_number' => '1009 5555 8877',
        'letter' => UploadedFile::fake()->createWithContent('letter.pdf', "%PDF-1.4\n%letter\n%%EOF")]), ['Accept' => 'application/json'])->assertOk()->json('data');
    expect($home['bank']['pending'])->toMatchArray(['status' => 'pending', 'account_ending' => '8877'])->and($home['bank']['pending'])->not->toHaveKey('number_to_phone');

    $s = api('GET', "purchasing/suppliers/{$this->supplier['id']}")->json('data');
    expect($s['bank']['pending'])->toMatchArray(['requested_via' => 'portal', 'requested_by' => 'Pieter', 'asked_by_me' => false])
        ->and(collect($s['documents'])->pluck('kind')->all())->toContain('bank_letter');
    expect(collect(api('GET', 'purchasing/suppliers')->json('data.suppliers'))->firstWhere('id', $this->supplier['id'])['bank_change_pending'])->toBeTrue();

    $i = invoiceIn($this, ['order_number' => 'PO-0001'], 'a1');
    expect($i['payment_hold'])->toBeTrue()->and(collect($i['checks'])->pluck('check')->all())->toContain('bank_change');
    expect(api('POST', "purchasing/bank-accounts/{$s['bank']['pending']['id']}/reject", ['note' => 'Rectron says they didn’t ask'])->assertOk()->json('data.pending'))->toBeNull();
});

it('blocks the same invoice twice, even with the number written differently, and the same file', function (): void {
    expect(InvoiceChecks::numberKey('INV-000123'))->toBe('123')->and(InvoiceChecks::numberKey('inv 123'))->toBe('123')->and(InvoiceChecks::numberKey('Tax Invoice #0042A'))->toBe('42a');
    $first = invoiceIn($this, ['invoice_number' => 'INV-000123'], 'f1');
    api('POST', "purchasing/supplier-invoices/{$first['id']}/confirm", ['reasons' => ['no_order' => 'Support contract']])->assertOk();

    $again = invoiceIn($this, ['invoice_number' => 'inv 123'], 'f2');
    expect($again['checks'][0])->toMatchArray(['check' => 'duplicate', 'level' => 'block'])->and($again['checks'][0]['other']['id'])->toBe($first['id']);
    api('POST', "purchasing/supplier-invoices/{$again['id']}/confirm", ['reasons' => ['duplicate' => 'I am sure', 'no_order' => 'x']])
        ->assertUnprocessable()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/duplicate');

    $lookAlike = invoiceIn($this, ['invoice_number' => 'INV-124', 'invoice_date' => '2026-12-23'], 'f3');
    expect(collect($lookAlike['checks'])->firstWhere('check', 'look_alike')['level'])->toBe('warn');
});

it('matches an invoice to its order and what arrived, and keeps the reason when someone pays more', function (): void {
    $o = api('POST', 'purchasing/orders', ['company_id' => $this->ekasi])->json('data');
    $o = api('PUT', "purchasing/orders/{$o['id']}", ['supplier_id' => $this->supplier['id'], 'prices_include_vat' => true,
        'lines' => [['description' => 'Laptop', 'quantity_milli' => 2000, 'unit_price_minor' => 57500]]])->json('data');
    api('POST', "purchasing/orders/{$o['id']}/send", ['channel' => 'shared'])->assertOk();
    api('POST', "purchasing/orders/{$o['id']}/receive", ['lines' => [['line_id' => $o['lines'][0]['id'], 'quantity_milli' => 1000]]])->assertCreated();

    // Billed for both laptops; only one arrived.
    $i = invoiceIn($this, ['order_number' => 'PO-0001'], 'm1');
    expect($i['order']['number'])->toBe('PO-0001');
    $not = collect($i['checks'])->firstWhere('check', 'not_received');
    expect($not['words'])->toBe('Only R 575.00 of goods arrived on PO-0001, R 1 150.00 invoiced.')
        ->and(collect($i['checks'])->pluck('check')->all())->not->toContain('over_order', 'matched');
    $refused = api('POST', "purchasing/supplier-invoices/{$i['id']}/confirm")->assertUnprocessable()->json();
    expect($refused['type'])->toEndWith('/checks')->and(array_column($refused['checks'], 'check'))->toBe(['not_received']);

    $done = api('POST', "purchasing/supplier-invoices/{$i['id']}/confirm", ['reasons' => ['not_received' => 'Second laptop arrives Friday; agreed to pay now']])->assertOk()->json('data');
    expect($done['overrides'][0])->toMatchArray(['check' => 'not_received', 'reason' => 'Second laptop arrives Friday; agreed to pay now']);

    // A second invoice on the same order goes over what was ordered.
    $more = invoiceIn($this, ['order_number' => 'PO-0001', 'invoice_number' => 'INV-90001', 'invoice_date' => '2026-12-01', 'subtotal' => 100, 'vat' => 15, 'total' => 115], 'm2');
    expect(collect($more['checks'])->firstWhere('check', 'over_order')['words'])->toBe('R 1 150.00 on order PO-0001, R 1 265.00 invoiced with earlier invoices.');
});

it('marks an invoice that matches its order and what arrived', function (): void {
    $o = api('POST', 'purchasing/orders', ['company_id' => $this->ekasi])->json('data');
    $o = api('PUT', "purchasing/orders/{$o['id']}", ['supplier_id' => $this->supplier['id'], 'prices_include_vat' => true,
        'lines' => [['description' => 'Laptop', 'quantity_milli' => 1000, 'unit_price_minor' => 115000]]])->json('data');
    api('POST', "purchasing/orders/{$o['id']}/send", ['channel' => 'shared'])->assertOk();
    api('POST', "purchasing/orders/{$o['id']}/receive", ['lines' => [['line_id' => $o['lines'][0]['id'], 'quantity_milli' => 1000]]])->assertCreated();
    $i = invoiceIn($this, ['order_number' => 'PO-0001', 'total' => 1150.5, 'subtotal' => 1000.5], 'ok1');
    expect($i['checks'])->toBe([['check' => 'matched', 'level' => 'ok', 'words' => 'Matches order PO-0001 and what arrived.']]);
    api('POST', "purchasing/supplier-invoices/{$i['id']}/confirm")->assertOk();
});

it('confirms a supplier invoice once when it’s confirmed twice at the same moment', function (): void {
    Event::fake([SupplierInvoiceConfirmed::class]);
    $i = invoiceIn($this, ['invoice_number' => 'INV-000777'], 'r1');
    // The other press finishes just after this one read the invoice as still to check.
    $raced = false;
    SupplierInvoice::retrieved(function (SupplierInvoice $m) use (&$raced, $i): void {
        if (! $raced && $m->id === $i['id']) {
            $raced = true;
            DB::table('purchasing_supplier_invoices')->where('id', $i['id'])->update(['status' => 'confirmed']);
        }
    });
    api('POST', "purchasing/supplier-invoices/{$i['id']}/confirm", ['reasons' => ['no_order' => 'Support contract']])->assertStatus(409)
        ->assertJsonPath('detail', 'This invoice has been confirmed.');
    Event::assertNotDispatched(SupplierInvoiceConfirmed::class);
});
