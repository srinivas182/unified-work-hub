<?php

declare(strict_types=1);

use App\Modules\Billing\Events\PaymentReceived;
use App\Modules\Integrations\Services\Gateways\Netcash;
use App\Modules\Integrations\Services\Gateways\Ozow;
use App\Modules\Integrations\Services\Gateways\Stripe;
use App\Modules\Integrations\Services\Gateways\Yoco;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 56B (ADR-0159): card payments through Stripe Checkout, the provider
 * dispatcher's currency filter, and each provider's signature check.
 */

function stripeSecret(): string
{
    return 'sk_'.'test_cardpaymentsabcdef123456';
}

function stripeWebhookSecret(): string
{
    return 'whsec_'.'cardpaymentsabcdef123456';
}

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->sessionPaid = true;
    $this->sessionAmount = null;
    Http::fake([
        'api.stripe.com/v1/checkout/sessions*' => function (HttpRequest $r) {
            $path = (string) parse_url($r->url(), PHP_URL_PATH);
            if ($r->method() === 'POST') {
                return Http::response(['id' => 'cs_test_abc123', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_abc123']);
            }
            if (str_ends_with($path, '/checkout/sessions')) {
                return Http::response(['object' => 'list', 'data' => []]);
            }

            return Http::response([
                'id' => basename($path), 'status' => $this->sessionPaid ? 'complete' : 'open',
                'payment_status' => $this->sessionPaid ? 'paid' : 'unpaid', 'amount_total' => $this->sessionAmount ?? 1150000,
                'payment_intent' => 'pi_test_1', 'client_reference_id' => $this->reference ?? '',
            ]);
        },
        'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'A21', 'expires_in' => 3600]),
    ]);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => true, 'vat_number' => '4123456789', 'bank_details' => 'FNB 62000000000'])->assertOk();
    api('PUT', 'integrations/stripe', ['company_id' => $this->ekasi, 'values' => ['secret_key' => stripeSecret(), 'webhook_secret' => stripeWebhookSecret()]])->assertOk();
    $i = api('POST', 'billing/invoices', ['company_id' => $this->ekasi])->json('data');
    api('PUT', "billing/invoices/{$i['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road', 'email' => 'accounts@orlandoclinic.co.za'],
        'lines' => [['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 1000, 'unit_price_minor' => 1000000]]]);
    $this->invoice = api('POST', "billing/invoices/{$i['id']}/issue")->assertOk()->json('data');
    $url = api('POST', "billing/invoices/{$i['id']}/send", ['channel' => 'link'])->json('data.url');
    $this->token = substr((string) $url, strrpos((string) $url, '/i/') + 3);
});

function cardPayer(object $t, string $method, string $path, array $body = []): TestResponse
{
    return $t->withHeader('Origin', $t->origin)->json($method, 'http://'.$t->ws->host().'/api/v1/'.$path, $body);
}

function stripeCreate(): HttpRequest
{
    return collect(Http::recorded())->first(fn ($pair) => $pair[0]->method() === 'POST' && str_ends_with($pair[0]->url(), '/v1/checkout/sessions'))[0];
}

it('offers Stripe on the invoice, starts Checkout for exactly what’s owed, and records it once Stripe confirms', function (): void {
    Event::fake([PaymentReceived::class]);
    expect(cardPayer($this, 'GET', "invoice-links/{$this->token}")->json('data.pay_with'))->toBe(['stripe']);

    $url = cardPayer($this, 'POST', "invoice-links/{$this->token}/pay", ['provider' => 'stripe'])->assertOk()->json('data.url');
    expect($url)->toBe('https://checkout.stripe.com/c/pay/cs_test_abc123');
    $create = stripeCreate();
    $this->reference = $create['client_reference_id'];
    expect($create['line_items'][0]['price_data']['unit_amount'] ?? $create['line_items[0][price_data][unit_amount]'] ?? null)->toBe(1150000)
        ->and($create->hasHeader('Authorization', 'Bearer '.stripeSecret()))->toBeTrue()
        ->and($create->hasHeader('Idempotency-Key', $this->reference))->toBeTrue();

    // Coming back is not proof: Stripe still says unpaid, so nothing is recorded.
    $this->sessionPaid = false;
    expect(cardPayer($this, 'GET', "invoice-links/{$this->token}/returned?reference={$this->reference}")->json('data.attempt'))->toBe('pending');
    // Stripe says it was for less: nothing is recorded.
    $this->sessionPaid = true;
    $this->sessionAmount = 100;
    expect(cardPayer($this, 'GET', "invoice-links/{$this->token}/returned?reference={$this->reference}")->json('data.owed_minor'))->toBe(1150000);

    $this->sessionAmount = null;
    $back = cardPayer($this, 'GET', "invoice-links/{$this->token}/returned?reference={$this->reference}")->assertOk()->json('data');
    expect($back)->toMatchArray(['owed_minor' => 0, 'attempt' => 'paid', 'pay_with' => []]);
    cardPayer($this, 'GET', "invoice-links/{$this->token}/returned?reference={$this->reference}"); // again: still one payment
    $inv = api('GET', "billing/invoices/{$this->invoice['id']}")->json('data');
    expect($inv['payments'])->toHaveCount(1)->and($inv['payments'][0])->toMatchArray(['method' => 'stripe', 'online' => true, 'amount_minor' => 1150000]);
    Event::assertDispatched(PaymentReceived::class, fn (PaymentReceived $e): bool => $e->paidInFull);
});

it('records a payment from Stripe’s signed webhook, and ignores forged or stale ones', function (): void {
    cardPayer($this, 'POST', "invoice-links/{$this->token}/pay", ['provider' => 'stripe'])->assertOk();
    $reference = stripeCreate()['client_reference_id'];
    $body = (string) json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
        'id' => 'cs_test_abc123', 'client_reference_id' => $reference, 'payment_status' => 'paid', 'status' => 'complete', 'amount_total' => 1150000, 'payment_intent' => 'pi_test_1']]]);
    $hook = fn (string $signature) => $this->call('POST', 'http://'.$this->ws->host().'/api/v1/billing/webhooks/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $body);
    $sign = fn (int $t, string $secret) => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, $secret);

    $hook($sign(time(), 'whsec_wrongsecretabcdef'))->assertStatus(400);
    $hook($sign(time() - 600, stripeWebhookSecret()))->assertStatus(400); // replayed later
    expect(api('GET', "billing/invoices/{$this->invoice['id']}")->json('data.paid_minor'))->toBe(0);

    $hook($sign(time(), stripeWebhookSecret()))->assertOk();
    $hook($sign(time(), stripeWebhookSecret()))->assertOk(); // Stripe retries: still one payment
    $inv = api('GET', "billing/invoices/{$this->invoice['id']}")->json('data');
    expect($inv['paid_minor'])->toBe(1150000)->and($inv['payments'])->toHaveCount(1);
});

it('offers only providers that take the invoice’s currency', function (): void {
    api('PUT', 'integrations/paypal', ['company_id' => $this->ekasi, 'values' => ['client_id' => 'AbCdEfGhIjKlMnOpQrStUvWx', 'client_secret' => 'secretvalue1234567890', 'mode' => 'test']])->assertOk();
    // PayPal doesn't take rand: a ZAR invoice offers Stripe only.
    expect(cardPayer($this, 'GET', "invoice-links/{$this->token}")->json('data.pay_with'))->toBe(['stripe']);
    cardPayer($this, 'POST', "invoice-links/{$this->token}/pay", ['provider' => 'paypal'])->assertUnprocessable();
});

it('checks each provider’s signature the way the provider signs', function (): void {
    $now = 1_767_000_000;
    $body = '{"id":"evt_1"}';
    $sig = hash_hmac('sha256', $now.'.'.$body, 'whsec_x');
    expect(Stripe::signed($body, "t={$now},v1={$sig}", 'whsec_x', $now))->toBeTrue()
        ->and(Stripe::signed($body, "t={$now},v1={$sig}", 'whsec_x', $now + 301))->toBeFalse()
        ->and(Stripe::signed($body.' ', "t={$now},v1={$sig}", 'whsec_x', $now))->toBeFalse();

    $key = random_bytes(24);
    $secret = 'whsec_'.base64_encode($key);
    $yoco = base64_encode(hash_hmac('sha256', 'msg_1.'.$now.'.'.$body, $key, true));
    $headers = ['webhook-id' => 'msg_1', 'webhook-timestamp' => (string) $now, 'webhook-signature' => 'v1,bad v1,'.$yoco];
    expect(Yoco::signed($body, $headers, $secret, $now))->toBeTrue()
        ->and(Yoco::signed($body, $headers, $secret, $now + 181))->toBeFalse()
        ->and(Yoco::signed($body, ['webhook-signature' => 'v1,'.$yoco] + $headers, 'whsec_'.base64_encode('other'), $now))->toBeFalse();

    expect(Netcash::proof('INV-1-ab', 1150000, 'service-key'))->toBe(substr(hash_hmac('sha256', 'INV-1-ab|1150000', 'service-key'), 0, 40))
        ->and(Netcash::proof('INV-1-ab', 1150001, 'service-key'))->not->toBe(Netcash::proof('INV-1-ab', 1150000, 'service-key'));

    // Ozow: SHA-512 of the fields in Ozow's order plus the private key, lower-cased.
    expect(Ozow::hash(['SiteCode' => 'ABC-123', 'Amount' => '11500.00'], 'PrivKey'))->toBe(hash('sha512', 'abc-12311500.00privkey'));
});

it('says plainly when a provider isn’t ready, instead of failing', function (): void {
    config(['services.netcash.vendor_key' => null]);
    api('PUT', 'integrations/netcash', ['company_id' => $this->ekasi, 'values' => ['service_key' => '11111111-2222-3333-4444-555555555555']]);
    $r = cardPayer($this, 'POST', "invoice-links/{$this->token}/pay", ['provider' => 'netcash']);
    expect($r->status())->toBeIn([422, 503]);
});
