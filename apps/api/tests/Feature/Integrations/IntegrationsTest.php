<?php

declare(strict_types=1);

use App\Modules\Integrations\Catalogue\PayFast;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Integrations\Contracts\IntegrationConnections;
use App\Modules\Integrations\Models\Connection;
use App\Modules\Integrations\Services\CompanyMailer;
use App\Support\Mail\SmtpServer;
use App\Support\Security\PublicHost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

// Made-up keys, assembled at runtime so secret scanners don't mistake them for real ones.
define('FAKE_SK_TEST', 'sk_'.'test_abcdef1234567890');
define('FAKE_PK_TEST', 'pk_'.'test_abcdef1234567890');
define('FAKE_SK_LIVE', 'sk_'.'live_ekasi1234567890');
define('FAKE_PK_LIVE', 'pk_'.'live_ekasi1234567890');
define('PAYSTACK_TEST', ['secret_key' => FAKE_SK_TEST, 'public_key' => FAKE_PK_TEST]);

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    $this->staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
    PublicHost::resolveWith(fn (string $host): array => str_contains($host, 'internal') ? ['10.0.0.5'] : ['196.22.132.10']);
});

afterEach(fn () => PublicHost::resolveWith(null));

/** Runs a check inside the workspace, the way a request would (row-level security). */
function inWorkspace(Closure $check): mixed
{
    return asPerson(test()->ws, test()->ws->owner->id, $check);
}

it('shows everything a company can connect, grouped, with the steps to get each key', function (): void {
    actAs($this->ws, $this->admin);
    $page = api('GET', 'integrations')->assertOk()->json('data');

    expect(array_column($page['categories'], 'key'))->toBe(['email_in', 'email_out', 'whatsapp', 'payments', 'banking', 'calendar', 'accounting']);
    $entries = collect($page['entries'])->keyBy('key');
    expect($entries->keys()->all())->toContain('paystack', 'payfast', 'ozow', 'yoco', 'peach', 'smtp', 'postmark', 'mailgun', 'imap', 'microsoft_mail', 'whatsapp', 'xero')
        ->and($entries['paystack']['connect'])->toBe('keys')
        ->and($entries['paystack']['steps'])->toHaveCount(3)
        ->and($entries['smtp']['presets'])->not->toBeEmpty()
        ->and($entries['xero']['connect'])->toBe('keys')->and($entries['sage']['connect'])->toBe('keys')->and($entries['simplepay']['connect'])->toBe('keys')
        ->and($entries['xero']['available'])->toBeTrue()
        // Microsoft needs platform keys from HQ first; an IMAP account never does.
        ->and($entries['microsoft_mail']['available'])->toBeFalse()
        ->and($entries['imap']['available'])->toBeTrue()
        ->and($page['manage'])->toBe(['group' => false, 'companies' => [$this->ekasi]]);
});

it('tests keys with the provider before saving them, and never shows a secret again', function (): void {
    Http::fake(['api.paystack.co/balance' => Http::response(['status' => true, 'data' => []])]);
    actAs($this->ws, $this->admin);

    $saved = api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => PAYSTACK_TEST])
        ->assertOk()->assertJsonPath('data.status', 'connected')->assertJsonPath('data.mode', 'test')
        ->assertJsonPath('data.message', 'Connected to Paystack in test mode.');
    expect(json_encode($saved->json()))->not->toContain(FAKE_SK_TEST)
        ->and($saved->json('data.settings'))->toBe(['public_key' => FAKE_PK_TEST]);
    Http::assertSent(fn ($r) => $r->url() === 'https://api.paystack.co/balance' && $r->hasHeader('Authorization', 'Bearer '.FAKE_SK_TEST));

    $page = api('GET', 'integrations')->json('data.entries');
    expect(json_encode($page))->not->toContain(FAKE_SK_TEST)
        ->and(inWorkspace(fn () => DB::table('integration_connections')->value('credentials')))->not->toContain(FAKE_SK_TEST);

    // Leaving the secret empty keeps the saved one.
    api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => ['secret_key' => '', 'public_key' => FAKE_PK_TEST]])->assertOk();
    Http::assertSentCount(2);
    expect(inWorkspace(fn () => Connection::query()->count()))->toBe(1);
});

it('saves nothing when the keys are wrong, and says so plainly', function (): void {
    Http::fake(['api.paystack.co/balance' => Http::response(['status' => false], 401)]);
    actAs($this->ws, $this->admin);

    api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => ['secret_key' => 'nope', 'public_key' => FAKE_PK_TEST]])
        ->assertUnprocessable()->assertJsonValidationErrors(['values.secret_key']);
    api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => ['secret_key' => 'sk_'.'live_abcdef1234567890', 'public_key' => FAKE_PK_TEST]])
        ->assertUnprocessable()->assertJsonValidationErrors(['values.public_key']);
    api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => PAYSTACK_TEST])
        ->assertUnprocessable()->assertJsonPath('detail', 'Paystack didn’t accept that secret key. Copy it again from API Keys & Webhooks.');
    expect(inWorkspace(fn () => Connection::query()->count()))->toBe(0);
});

it('checks each payment provider against its real API', function (): void {
    Http::fake([
        'api.payfast.co.za/ping*' => Http::response('"API v1"'),
        'api.ozow.com/GetBanks*' => Http::response([]),
        'payments.yoco.com/api/webhooks' => Http::response(['subscriptions' => []]),
        'sandbox-dashboard.peachpayments.com/api/oauth/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
    ]);
    actAs($this->ws, $this->admin);

    api('PUT', 'integrations/payfast', ['company_id' => $this->ekasi, 'values' => ['merchant_id' => '10000100', 'merchant_key' => '46f0cd694581a', 'passphrase' => 'jt7NOE43FZPn', 'mode' => 'test']])
        ->assertOk()->assertJsonPath('data.message', 'Connected to Payfast sandbox.');
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.payfast.co.za/ping?testing=true') && $r->hasHeader('merchant-id', '10000100') && strlen($r->header('signature')[0]) === 32);
    api('PUT', 'integrations/ozow', ['company_id' => $this->ekasi, 'values' => ['site_code' => 'TST-TST-001', 'api_key' => 'key', 'private_key' => 'pk', 'mode' => 'test']])
        ->assertOk()->assertJsonPath('data.message', 'Connected to Ozow. Your private key is checked with the first payment.');
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.ozow.com/GetBanks?siteCode=TST-TST-001') && $r->hasHeader('ApiKey', 'key'));
    api('PUT', 'integrations/yoco', ['company_id' => $this->ekasi, 'values' => ['secret_key' => 'sk_'.'live_1234567890abcd']])->assertOk()->assertJsonPath('data.mode', 'live');
    api('PUT', 'integrations/peach', ['company_id' => $this->ekasi, 'values' => ['entity_id' => str_repeat('a1', 16), 'client_id' => 'client1234567', 'client_secret' => 's', 'merchant_id' => 'merchant12345', 'mode' => 'test']])
        ->assertOk()->assertJsonPath('data.mode', 'test');

    expect(inWorkspace(fn () => app(IntegrationConnections::class)->connectedIn($this->ekasi, 'payments')))->toBe(['ozow', 'payfast', 'peach', 'yoco']);
});

it('signs PayFast requests the way PayFast expects', function (): void {
    // Sorted name=value pairs, URL-encoded, with the passphrase, MD5-hashed.
    expect(PayFast::signature(['merchant-id' => '10000100', 'version' => 'v1', 'timestamp' => '2026-12-22T10:00:00+02:00'], 'jt7NOE43FZPn'))
        ->toBe(md5('merchant-id=10000100&passphrase=jt7NOE43FZPn&timestamp='.urlencode('2026-12-22T10:00:00+02:00').'&version=v1'));
});

it('uses a company’s own connection before the group’s', function (): void {
    Http::fake(['api.paystack.co/balance' => Http::response(['status' => true])]);
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'integrations/paystack', ['company_id' => null, 'values' => PAYSTACK_TEST])->assertOk();
    api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => ['secret_key' => FAKE_SK_LIVE, 'public_key' => FAKE_PK_LIVE]])->assertOk();

    asPerson($this->ws, $this->ws->owner->id, function (): void {
        $connections = app(IntegrationConnections::class);
        expect($connections->for($this->ekasi, 'paystack')['credentials']['secret_key'])->toBe(FAKE_SK_LIVE)
            ->and($connections->for($this->julo, 'paystack')['credentials']['secret_key'])->toBe(FAKE_SK_TEST)
            ->and($connections->for($this->julo, 'yoco'))->toBeNull();
    });
});

it('lets only people who manage connections change them; finance can look', function (): void {
    Http::fake(['api.paystack.co/balance' => Http::response(['status' => true])]);
    actAs($this->ws, $this->admin);
    $id = api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => PAYSTACK_TEST])->json('data.id');
    api('PUT', 'integrations/paystack', ['company_id' => null, 'values' => PAYSTACK_TEST])->assertForbidden();

    actAs($this->ws, $this->finance);
    expect(collect(api('GET', 'integrations')->json('data.entries'))->firstWhere('key', 'paystack')['connections'])->toHaveCount(1);
    api('POST', "integrations/connections/{$id}/test")->assertForbidden();
    api('DELETE', "integrations/connections/{$id}")->assertForbidden();

    actAs($this->ws, $this->staff);
    expect(collect(api('GET', 'integrations')->json('data.entries'))->firstWhere('key', 'paystack')['connections'])->toBe([]);
    api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => PAYSTACK_TEST])->assertForbidden();
});

it('keeps one company’s connections out of another company and workspace', function (): void {
    Http::fake(['api.paystack.co/balance' => Http::response(['status' => true])]);
    actAs($this->ws, $this->admin);
    $id = api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => PAYSTACK_TEST])->json('data.id');

    actAs($this->ws, $this->juloAdmin);
    expect(collect(api('GET', 'integrations')->json('data.entries'))->firstWhere('key', 'paystack')['connections'])->toBe([]);
    api('POST', "integrations/connections/{$id}/test")->assertNotFound();
    api('DELETE', "integrations/connections/{$id}")->assertNotFound();
    api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => PAYSTACK_TEST])->assertForbidden();

    $other = Workspace::create();
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->deleteJson($other->url("integrations/connections/{$id}"))->assertNotFound();
    expect(inWorkspace(fn () => Connection::query()->count()))->toBe(1);
});

it('marks a connection that stops working, and removes it on request', function (): void {
    Http::fake(['api.paystack.co/balance' => Http::sequence()->push(['status' => true])->push(['status' => false], 401)]);
    actAs($this->ws, $this->admin);
    $id = api('PUT', 'integrations/paystack', ['company_id' => $this->ekasi, 'values' => PAYSTACK_TEST])->json('data.id');

    api('POST', "integrations/connections/{$id}/test")->assertOk()->assertJsonPath('data.status', 'needs_attention')
        ->assertJsonPath('data.detail', 'Paystack didn’t accept that secret key. Copy it again from API Keys & Webhooks.');
    asPerson($this->ws, $this->admin->id, fn () => expect(app(IntegrationConnections::class)->for($this->ekasi, 'paystack'))->toBeNull());

    api('DELETE', "integrations/connections/{$id}")->assertNoContent();
    expect(inWorkspace(fn () => Connection::query()->count()))->toBe(0);
    expect(inWorkspace(fn () => DB::table('audit_events')->where('action', 'like', 'integrations.connection.%')->orderBy('occurred_at')->orderBy('id')->pluck('action')->all()))
        ->toBe(['integrations.connection.saved', 'integrations.connection.tested', 'integrations.connection.removed']);
});

it('connects one way of sending email per company, checks the mail server first, and won’t reach private addresses', function (): void {
    $smtp = new class extends SmtpServer
    {
        public array $calls = [];

        public ?string $answer = null;

        public function problem(string $host, int $port, string $encryption, string $username, string $password): ?string
        {
            $this->calls[] = [$host, $port, $encryption, $username];

            return $this->answer;
        }
    };
    app()->instance(SmtpServer::class, $smtp);
    Http::fake(['api.postmarkapp.com/server' => Http::response(['Name' => 'Ekasi'])]);
    actAs($this->ws, $this->admin);

    $smtpValues = ['host' => 'mail.ekasi.co.za', 'port' => '465', 'encryption' => 'ssl', 'username' => 'accounts@ekasi.co.za', 'password' => 'pw', 'from_address' => 'accounts@ekasi.co.za', 'from_name' => ''];
    api('PUT', 'integrations/smtp', ['company_id' => $this->ekasi, 'values' => [...$smtpValues, 'host' => 'mail.internal']])
        ->assertUnprocessable()->assertJsonValidationErrors(['values.host' => 'mail.internal points to a private address, so we can’t connect to it.']);
    api('PUT', 'integrations/smtp', ['company_id' => $this->ekasi, 'values' => [...$smtpValues, 'port' => '3306']])->assertUnprocessable()->assertJsonValidationErrors(['values.port']);
    expect($smtp->calls)->toBe([]);

    $smtp->answer = 'The mail server didn’t accept that username and password.';
    api('PUT', 'integrations/smtp', ['company_id' => $this->ekasi, 'values' => $smtpValues])->assertUnprocessable()->assertJsonPath('detail', $smtp->answer);
    $smtp->answer = null;
    api('PUT', 'integrations/smtp', ['company_id' => $this->ekasi, 'values' => $smtpValues])->assertOk()->assertJsonPath('data.label', 'accounts@ekasi.co.za');
    expect($smtp->calls[1])->toBe(['mail.ekasi.co.za', 465, 'ssl', 'accounts@ekasi.co.za']);

    // Postmark replaces the mail server: one way of sending per company.
    api('PUT', 'integrations/postmark', ['company_id' => $this->ekasi, 'values' => ['token' => '1a2b3c4d-1a2b-1a2b-1a2b-1a2b3c4d5e6f', 'from_address' => 'hello@ekasi.co.za']])
        ->assertOk()->assertJsonPath('data.message', 'Connected to Postmark server “Ekasi”.');
    expect(inWorkspace(fn () => Connection::query()->pluck('provider')->all()))->toBe(['postmark']);
    asPerson($this->ws, $this->admin->id, function (): void {
        expect(app(CompanyMail::class)->from($this->ekasi))->toBe(['address' => 'hello@ekasi.co.za', 'name' => null])
            ->and(app(CompanyMail::class)->from($this->julo))->toBeNull()
            ->and(CompanyMailer::config(Connection::query()->firstOrFail()))->toBe(['transport' => 'postmark', 'token' => '1a2b3c4d-1a2b-1a2b-1a2b-1a2b3c4d5e6f']);
    });
});

it('sends a test email to the person who asks', function (): void {
    Mail::fake();
    actAs($this->ws, $this->admin);
    api('POST', 'integrations/test-email', ['company_id' => $this->ekasi])->assertOk()->assertJsonPath('data.sent_to', $this->admin->email);
    actAs($this->ws, $this->staff);
    api('POST', 'integrations/test-email', ['company_id' => $this->ekasi])->assertForbidden();
});
