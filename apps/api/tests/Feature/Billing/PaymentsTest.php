<?php

declare(strict_types=1);

use App\Modules\Billing\Events\PaymentReceived;
use App\Modules\Billing\Models\PaymentAttempt;
use App\Modules\Billing\Models\PaymentCheck;
use App\Modules\Billing\Notifications\InvoicePaid;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Support\Mail\DocumentEmail;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

final class PaymentsTestWhatsApp implements WhatsAppActions
{
    /** @var list<array{to: string, body: string, template: string}> */
    public array $messages = [];

    public function available(?string $companyId): bool
    {
        return true;
    }

    public function send(?string $companyId, string $toPhone, string $body, array $buttons, array $templateParameters, ?string $template = null): bool
    {
        return true;
    }

    public function message(?string $companyId, string $toPhone, string $body, string $template, array $templateParameters): bool
    {
        $this->messages[] = ['to' => $toPhone, 'body' => $body, 'template' => $template];

        return true;
    }

    public function reply(?string $companyId, string $toPhone, string $body): bool
    {
        return true;
    }
}

function paystackSecret(): string
{
    return 'sk_'.'test_paymentsabcdef123456';
}

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->wa = new PaymentsTestWhatsApp;
    app()->instance(WhatsAppActions::class, $this->wa);
    $this->paystackStatus = 'success';
    $this->paystackAmount = null;
    Http::fake([
        'api.paystack.co/balance' => Http::response(['status' => true, 'data' => []]),
        'api.paystack.co/transaction/initialize' => fn (HttpRequest $r) => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc123', 'reference' => $r['reference']]]),
        'api.paystack.co/transaction/verify/*' => function (HttpRequest $r) {
            $reference = basename(parse_url($r->url(), PHP_URL_PATH) ?: '');

            return Http::response(['status' => true, 'data' => ['status' => $this->paystackStatus, 'reference' => $reference, 'amount' => $this->paystackAmount ?? $this->owed, 'id' => 99881]]);
        },
        'api.payfast.co.za/ping*' => Http::response('"API v1"'),
        'sandbox.payfast.co.za/eng/query/validate' => Http::response('VALID'),
    ]);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('job_lead', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
    actAs($this->ws, $this->admin);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'bank_details' => 'FNB 62000000000'])->assertOk();
    api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => ['secret_key' => paystackSecret(), 'public_key' => 'pk_'.'test_paymentsabcdef123456']])->assertOk();
    api('PUT', 'integrations/payfast', ['company_id' => $this->ekasi, 'values' => ['merchant_id' => '10000100', 'merchant_key' => '46f0cd694581a', 'passphrase' => 'jt7NOE43FZPn', 'mode' => 'test']])->assertOk();
    actAs($this->ws, $this->sipho);
    $i = api('POST', 'billing/invoices', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road', 'email' => 'accounts@orlandoclinic.co.za', 'phone' => '+27825550142'],
        'due_on' => now('Africa/Johannesburg')->addDays(14)->toDateString(),
        'lines' => [['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 1000, 'unit_price_minor' => 1000000]]]);
    $this->invoice = api('POST', "billing/invoices/{$i['id']}/issue")->assertOk()->json('data');
    $this->owed = 1150000;
});

function invoiceToken(string $url): string
{
    return substr($url, strrpos($url, '/i/') + 3);
}

function payer(object $t, string $method, string $path, array $body = []): TestResponse
{
    return $t->withHeader('Origin', $t->origin)->json($method, 'http://'.$t->ws->host().'/api/v1/'.$path, $body);
}

it('emails the invoice with its PDF and a pay link; the client sees what’s owed and how to pay', function (): void {
    $sent = api('POST', "billing/invoices/{$this->invoice['id']}/send", ['channel' => 'email', 'to' => 'accounts@orlandoclinic.co.za'])->assertOk()->json('data');
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m): bool => $m->hasTo('accounts@orlandoclinic.co.za') && $m->url === $sent['url'] && str_starts_with((string) $m->pdf, '%PDF') && $m->buttonLabel === 'View and pay the invoice');
    $page = payer($this, 'GET', 'invoice-links/'.invoiceToken($sent['url']))->assertOk()->json('data');
    expect($page)->toMatchArray(['number' => 'INV-0001', 'owed_minor' => 1150000, 'paid_minor' => 0, 'bank_details' => 'FNB 62000000000', 'reference' => 'INV-0001'])
        ->and($page['pay_with'])->toBe(['paystack', 'payfast']);

    $draft = api('POST', 'billing/invoices', ['company_id' => $this->ekasi])->json('data');
    api('POST', "billing/invoices/{$draft['id']}/send", ['channel' => 'link'])->assertStatus(409);
});

it('takes a Paystack payment for exactly what’s owed and confirms it with Paystack, not the browser', function (): void {
    Event::fake([PaymentReceived::class]);
    $token = invoiceToken(api('POST', "billing/invoices/{$this->invoice['id']}/send", ['channel' => 'link'])->json('data.url'));
    expect(payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack'])->assertOk()->json('data.url'))->toBe('https://checkout.paystack.com/abc123');
    $init = collect(Http::recorded())->first(fn ($pair) => str_contains($pair[0]->url(), 'transaction/initialize'))[0];
    expect($init['amount'])->toBe(1150000)->and($init['email'])->toBe('accounts@orlandoclinic.co.za')->and($init['currency'])->toBe('ZAR')
        ->and($init->hasHeader('Authorization', 'Bearer '.paystackSecret()))->toBeTrue();

    // Paystack says it was for less: nothing is recorded, and finance is asked to check it (R1).
    $this->paystackAmount = 100;
    $back = payer($this, 'GET', "invoice-links/{$token}/returned?reference={$init['reference']}")->assertOk()->json('data');
    expect($back['owed_minor'])->toBe(1150000)->and($back['attempt'])->toBe('mismatch');

    $this->paystackAmount = null;
    $back = payer($this, 'GET', "invoice-links/{$token}/returned?reference={$init['reference']}")->assertOk()->json('data');
    expect($back)->toMatchArray(['owed_minor' => 0, 'paid_minor' => 1150000, 'attempt' => 'paid', 'pay_with' => []]);
    payer($this, 'GET', "invoice-links/{$token}/returned?reference={$init['reference']}"); // repeated: still one payment

    $inv = api('GET', "billing/invoices/{$this->invoice['id']}")->json('data');
    expect($inv['payments'])->toHaveCount(1)->and($inv['payments'][0])->toMatchArray(['method' => 'paystack', 'online' => true, 'amount_minor' => 1150000])
        ->and($inv['next_reminder_at'])->toBeNull();
    Event::assertDispatched(PaymentReceived::class, fn (PaymentReceived $e): bool => $e->paidInFull && $e->amountMinor === 1150000);
    Notification::assertSentTo($this->sipho, InvoicePaid::class);
    payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack'])->assertStatus(409);
});

it('accepts only genuine provider notifications', function (): void {
    $token = invoiceToken(api('POST', "billing/invoices/{$this->invoice['id']}/send", ['channel' => 'link'])->json('data.url'));
    payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack']);
    $reference = collect(Http::recorded())->first(fn ($pair) => str_contains($pair[0]->url(), 'transaction/initialize'))[0]['reference'];
    $body = json_encode(['event' => 'charge.success', 'data' => ['status' => 'success', 'reference' => $reference, 'amount' => 1150000, 'id' => 5]]);
    $hook = fn (string $signature) => $this->call('POST', 'http://'.$this->ws->host().'/api/v1/billing/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature], $body);

    $hook('forged')->assertStatus(400);
    expect(api('GET', "billing/invoices/{$this->invoice['id']}")->json('data.paid_minor'))->toBe(0);
    $hook(hash_hmac('sha512', (string) $body, paystackSecret()))->assertOk();
    expect(api('GET', "billing/invoices/{$this->invoice['id']}")->json('data.paid_minor'))->toBe(1150000);
});

it('sends the payer to Payfast with a signed form and records Payfast’s confirmed notification', function (): void {
    $token = invoiceToken(api('POST', "billing/invoices/{$this->invoice['id']}/send", ['channel' => 'link'])->json('data.url'));
    $url = payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'payfast'])->assertOk()->json('data.url');
    expect($url)->toStartWith('https://sandbox.payfast.co.za/eng/process?');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $form);
    expect($form['amount'])->toBe('11500.00')->and($form['merchant_id'])->toBe('10000100')->and(strlen($form['signature']))->toBe(32);

    $itn = ['m_payment_id' => $form['m_payment_id'], 'pf_payment_id' => '1089250', 'payment_status' => 'COMPLETE', 'amount_gross' => '11500.00', 'merchant_id' => '10000100'];
    $sign = fn (array $f): string => md5(implode('&', array_map(fn ($k, $v) => $k.'='.urlencode($v), array_keys($f), $f)).'&passphrase='.urlencode('jt7NOE43FZPn'));
    $notify = basename((string) parse_url($form['notify_url'], PHP_URL_PATH));
    $this->post('http://'.$this->ws->host().'/api/v1/billing/webhooks/payfast/'.$notify, $itn + ['signature' => 'bad'])->assertStatus(400);
    $this->post('http://'.$this->ws->host().'/api/v1/billing/webhooks/payfast/'.$notify, $itn + ['signature' => $sign($itn)])->assertOk();
    expect(api('GET', "billing/invoices/{$this->invoice['id']}")->json('data'))->toMatchArray(['paid_minor' => 1150000])
        ->and(api('GET', "billing/invoices/{$this->invoice['id']}")->json('data.payments.0.method'))->toBe('payfast');
});

it('records EFT payments by hand, never more than is owed, and removes mistakes', function (): void {
    $today = now('Africa/Johannesburg')->toDateString();
    api('POST', "billing/invoices/{$this->invoice['id']}/payments", ['amount_minor' => 2000000, 'method' => 'eft', 'received_on' => $today])->assertStatus(422);
    $after = api('POST', "billing/invoices/{$this->invoice['id']}/payments", ['amount_minor' => 500000, 'method' => 'eft', 'received_on' => $today, 'reference' => 'FNB 123'])->assertCreated()->json('data');
    expect($after)->toMatchArray(['paid_minor' => 500000, 'balance_minor' => 650000]);
    api('DELETE', "billing/payments/{$after['payments'][0]['id']}")->assertNoContent();
    expect(api('GET', "billing/invoices/{$this->invoice['id']}")->json('data.balance_minor'))->toBe(1150000);
});

it('shows who owes us by how late, and sends polite reminders on the chosen days, WhatsApp first', function (): void {
    $board = api('GET', "billing/receivables?company_id={$this->ekasi}")->assertOk()->json('data');
    expect($board['buckets']['not_due'])->toBe(1150000)->and($board['clients'][0])->toMatchArray(['name' => 'Orlando Clinic', 'owed_minor' => 1150000, 'late_minor' => 0]);
    expect(api('GET', "billing/invoices/{$this->invoice['id']}")->json('data.next_reminder_at'))->not->toBeNull();

    // 3 days before the due date, at 09:00 in South Africa.
    Carbon::setTestNow(Carbon::parse(now('Africa/Johannesburg')->addDays(11)->toDateString().' 09:05', 'Africa/Johannesburg'));
    $this->artisan('billing:reminders')->assertSuccessful();
    expect($this->wa->messages)->toHaveCount(1)
        ->and($this->wa->messages[0])->toMatchArray(['to' => '+27825550142', 'template' => 'uwh_payment_reminder'])
        ->and($this->wa->messages[0]['body'])->toContain('friendly reminder')->toContain('is due on')->toContain('/i/');
    $this->artisan('billing:reminders'); // nothing more until the next day on the list
    expect($this->wa->messages)->toHaveCount(1);

    // 20 days late: in the 1–30 bucket; "Remind now" works; paying stops reminders.
    Carbon::setTestNow(Carbon::now()->addDays(23));
    $board = api('GET', "billing/receivables?company_id={$this->ekasi}")->json('data');
    expect($board['buckets']['days_1_30'])->toBe(1150000)->and($board['invoices'][0]['days_late'])->toBeGreaterThan(15);
    expect(api('POST', "billing/invoices/{$this->invoice['id']}/remind")->assertOk()->json('data.channel'))->toBe('whatsapp');
    api('POST', "billing/invoices/{$this->invoice['id']}/payments", ['amount_minor' => 1150000, 'method' => 'eft', 'received_on' => now('Africa/Johannesburg')->toDateString()])->assertCreated();
    api('POST', "billing/invoices/{$this->invoice['id']}/remind")->assertStatus(409);
    expect(api('GET', "billing/receivables?company_id={$this->ekasi}")->json('data.total_minor'))->toBe(0);
    Carbon::setTestNow();
});

it('keeps payments and the board to their company and group', function (): void {
    $token = invoiceToken(api('POST', "billing/invoices/{$this->invoice['id']}/send", ['channel' => 'link'])->json('data.url'));
    actAs($this->ws, $this->juloAdmin);
    api('POST', "billing/invoices/{$this->invoice['id']}/payments", ['amount_minor' => 1, 'method' => 'eft', 'received_on' => now()->toDateString()])->assertNotFound();
    api('POST', "billing/invoices/{$this->invoice['id']}/remind")->assertNotFound();
    api('GET', "billing/receivables?company_id={$this->ekasi}")->assertForbidden();

    $other = Workspace::create();
    actAs($other, $other->owner);
    $o = 'http://'.$other->host();
    $this->withHeader('Origin', $o)->getJson($other->url("invoice-links/{$token}"))->assertNotFound();
    $this->withHeader('Origin', $o)->postJson($other->url("billing/invoices/{$this->invoice['id']}/send"), ['channel' => 'link'])->assertNotFound();
});

/* R1 (ADR-0167): money safety on payment links. */

it('asks the provider about a payment started moments ago before taking a second one', function (): void {
    $token = invoiceToken(api('POST', "billing/invoices/{$this->invoice['id']}/send", ['channel' => 'link'])->json('data.url'));
    $this->paystackStatus = 'ongoing';
    payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack'])->assertOk();
    // The client paid in the first tab, then presses Pay again in a second one.
    $this->paystackStatus = 'success';
    payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack'])->assertStatus(409)->assertJsonPath('detail', 'This invoice is already paid. Thank you.');
    expect(api('GET', "billing/invoices/{$this->invoice['id']}")->json('data.payments'))->toHaveCount(1);
});

it('records a second payment the client really made, and tells finance it was paid twice', function (): void {
    $token = invoiceToken(api('POST', "billing/invoices/{$this->invoice['id']}/send", ['channel' => 'link'])->json('data.url'));
    $this->paystackStatus = 'failed';
    payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack'])->assertOk(); // first tab, not finished yet
    Carbon::setTestNow(now()->addHour());
    $second = payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack'])->assertOk();
    $refs = collect(Http::recorded())->filter(fn ($p) => str_contains($p[0]->url(), 'transaction/initialize'))->map(fn ($p) => $p[0]['reference'])->values();
    // Both tabs went through in the end.
    $this->paystackStatus = 'success';
    foreach ($refs as $ref) {
        payer($this, 'GET', "invoice-links/{$token}/returned?reference={$ref}");
    }
    $inv = api('GET', "billing/invoices/{$this->invoice['id']}")->json('data');
    expect($inv['payments'])->toHaveCount(2);
    expect(payer($this, 'GET', "invoice-links/{$token}")->json('data.overpaid_minor'))->toBe(1150000);
    Notification::assertSentTo($this->sipho, InvoicePaid::class, fn (InvoicePaid $n) => $n->overpaid === 'R 11 500.00');
    Carbon::setTestNow();
});

it('lets clients pay part of an invoice only when the company allows it, within its limits', function (): void {
    $token = invoiceToken(api('POST', "billing/invoices/{$this->invoice['id']}/send", ['channel' => 'link'])->json('data.url'));
    payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack', 'amount' => 500000])->assertStatus(422)->assertJsonPath('title', 'Pay the whole amount');
    expect(payer($this, 'GET', "invoice-links/{$token}")->json('data.part_payments'))->toBeNull();

    actAs($this->ws, $this->admin);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'part_payments_on' => true, 'part_payment_min_minor' => 100000])->assertOk();
    expect(payer($this, 'GET', "invoice-links/{$token}")->json('data.part_payments'))->toBe(['min_minor' => 100000]);
    payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack', 'amount' => 5000])->assertStatus(422);
    payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack', 'amount' => 2000000])->assertStatus(422);
    payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack', 'amount' => 500000])->assertOk();
    $init = collect(Http::recorded())->last(fn ($p) => str_contains($p[0]->url(), 'transaction/initialize'))[0];
    expect($init['amount'])->toBe(500000);
    $this->owed = 500000;
    $back = payer($this, 'GET', "invoice-links/{$token}/returned?reference={$init['reference']}")->json('data');
    expect($back['owed_minor'])->toBe(650000)->and($back['paid_minor'])->toBe(500000);
});

it('asks the provider itself about a payment it never reported, and closes it after two days', function (): void {
    $token = invoiceToken(api('POST', "billing/invoices/{$this->invoice['id']}/send", ['channel' => 'link'])->json('data.url'));
    $this->paystackStatus = 'ongoing';
    payer($this, 'POST', "invoice-links/{$token}/pay", ['provider' => 'paystack'])->assertOk();
    expect(PaymentCheck::query()->count())->toBe(1);

    Carbon::setTestNow(now()->addMinutes(11));
    $this->artisan('billing:check-payments')->expectsOutput('Checking waiting payments for 1 workspaces.');
    expect(api('GET', "billing/invoices/{$this->invoice['id']}")->json('data.paid_minor'))->toBe(0)
        ->and(PaymentCheck::query()->sole()->tries)->toBe(1);

    $this->paystackStatus = 'success';
    Carbon::setTestNow(now()->addMinutes(31));
    $this->artisan('billing:check-payments');
    expect(api('GET', "billing/invoices/{$this->invoice['id']}")->json('data.paid_minor'))->toBe(1150000)
        ->and(PaymentCheck::query()->count())->toBe(0);
    Carbon::setTestNow();

    // A payment with no answer for two days is closed.
    $second = api('POST', 'billing/invoices', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "billing/invoices/{$second['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road'], 'lines' => [['kind' => 'item', 'description' => 'Cable', 'quantity_milli' => 1000, 'unit_price_minor' => 10000]]]);
    api('POST', "billing/invoices/{$second['id']}/issue")->assertOk();
    $token2 = invoiceToken(api('POST', "billing/invoices/{$second['id']}/send", ['channel' => 'link'])->json('data.url'));
    $this->paystackStatus = 'ongoing';
    payer($this, 'POST', "invoice-links/{$token2}/pay", ['provider' => 'paystack', 'email' => 'accounts@orlandoclinic.co.za'])->assertOk();
    Carbon::setTestNow(now()->addDays(3));
    $this->artisan('billing:check-payments');
    expect(PaymentCheck::query()->count())->toBe(0)
        ->and($this->ws->within(fn () => PaymentAttempt::query()->where('invoice_id', $second['id'])->sole()->status))->toBe('expired');
    Carbon::setTestNow();
});

it('answers an account-wide webhook about someone else’s payment with 200, so the provider keeps the webhook on', function (): void {
    $body = (string) json_encode(['event' => 'charge.success', 'data' => ['status' => 'success', 'reference' => 'SHOP-ORDER-991', 'amount' => 5000, 'id' => 7]]);
    $this->withHeader('Origin', $this->origin)->call('POST', 'http://'.$this->ws->host().'/api/v1/billing/webhooks/paystack', [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, paystackSecret())], $body)->assertOk();
    // A made-up attempt address is still refused.
    $this->call('POST', 'http://'.$this->ws->host().'/api/v1/billing/webhooks/payfast/'.Str::uuid7(), ['payment_status' => 'COMPLETE'])->assertStatus(400);
});

it('doesn’t record the same payment twice when it’s sent twice', function (): void {
    $today = now('Africa/Johannesburg')->toDateString();
    $id = $this->invoice['id'];
    api('POST', "billing/invoices/{$id}/payments", ['amount_minor' => 300000, 'method' => 'eft', 'received_on' => $today, 'reference' => 'FNB 555'])->assertCreated();
    // Pressed twice, or two people typing in the same EFT: same reference.
    api('POST', "billing/invoices/{$id}/payments", ['amount_minor' => 300000, 'method' => 'eft', 'received_on' => $today, 'reference' => 'FNB 555'])->assertStatus(409)
        ->assertJsonPath('detail', 'A payment of R 3 000.00 with reference “FNB 555” on this day is already on this invoice. Check the payments list before adding it again.');
    // No reference: the same amount, day and method from the same person a moment later.
    api('POST', "billing/invoices/{$id}/payments", ['amount_minor' => 100000, 'method' => 'cash', 'received_on' => $today])->assertCreated();
    api('POST', "billing/invoices/{$id}/payments", ['amount_minor' => 100000, 'method' => 'cash', 'received_on' => $today])->assertStatus(409);
    // A genuine second cash payment later on is fine.
    $this->travel(5)->minutes();
    api('POST', "billing/invoices/{$id}/payments", ['amount_minor' => 100000, 'method' => 'cash', 'received_on' => $today])->assertCreated();
    expect(api('GET', "billing/invoices/{$id}")->json('data.payments'))->toHaveCount(3)
        ->and(api('GET', "billing/invoices/{$id}")->json('data.paid_minor'))->toBe(500000);
});
