<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\Hq\Models\HqInvoice;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\PartnerLedger;
use App\Modules\Hq\Models\PlatformSetting;
use App\Modules\Hq\Notifications\PartnerMail;
use App\Modules\Hq\Services\CustomerAccount;
use App\Modules\Hq\Services\Partners\PartnerCommissions;
use App\Support\Security\RequestSignature;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 46A (ADR-0131): the partner programme. Done-when: a partner
 * onboards a customer and is credited.
 */
beforeEach(function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-03-02 09:00', 'Africa/Johannesburg'));
    $this->app->instance(EdgeRoutePublisher::class, new class implements EdgeRoutePublisher
    {
        public function put(string $host, array $route): void {}

        public function delete(string $host): void {}
    });
    $this->cellSecret = Str::random(64);
    Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => $this->cellSecret]);
    Http::fake(['za-1.example/*' => Http::response(['status' => 'ok'])]);
    Package::create(['key' => 'starter', 'version' => 1, 'name' => 'Starter', 'status' => 'published', 'modules' => [], 'features' => [], 'price_per_seat_minor' => 19900,
        'currency' => 'ZAR', 'min_seats' => 1, 'guests_free' => true, 'limits' => [], 'trial_days' => 14]);
    foreach (['billing.seller_vat_number' => '4123456789', 'billing.seller_address' => '1 Vilakazi St, Soweto'] as $k => $v) {
        PlatformSetting::query()->create(['key' => $k, 'value' => $v]);
    }
    $this->origin = 'http://hq.uwh.test';
    $staff = HqStaff::create(['name' => 'Finance Person', 'email' => 'finance@uwh.example', 'password' => 'a-very-long-hq-password', 'role' => 'finance']);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    $this->staff = $staff;
    $this->hqSignIns = -1;
});

afterEach(fn () => Carbon::setTestNow());

function asHq(): void
{
    $offsets = [0, 1, -1];
    $i = ++test()->hqSignIns;
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => 'finance@uwh.example', 'password' => 'a-very-long-hq-password', 'code' => totp((string) test()->staff->two_factor_secret, $offsets[$i % 3])])->assertOk();
}

function hqCall(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

function partnerPortal(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://partners.uwh.test')->json($method, 'http://partners.uwh.test/api/v1/partners/'.$path, $body);
}

/** The emailed link's token for the last mail of a kind sent to an address. */
function partnerMailUrl(string $email, string $kind): string
{
    $url = '';
    Notification::assertSentTo(new AnonymousNotifiable, PartnerMail::class, function (PartnerMail $n, array $channels, AnonymousNotifiable $to) use ($email, $kind, &$url): bool {
        if ($n->kind === $kind && ($to->routes['mail'] ?? null) === $email) {
            $url = $n->url;

            return true;
        }

        return false;
    });

    return $url;
}

/** The workspace's cell reports it to the control plane, with the referral code it signed up with. */
function cellReports(string $groupId, ?string $ref): void
{
    $path = "/internal/v1/directory/groups/{$groupId}";
    $json = json_encode(['slug' => 'mzansi-'.substr($groupId, -6), 'name' => 'Mzansi Plumbing', 'status' => 'trial', 'hosts' => [['host' => 'mzansi-'.substr($groupId, -6).'.uwh.test', 'is_primary' => true]], 'referral_code' => $ref], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $headers = RequestSignature::headers('za-1', test()->cellSecret, 'PUT', $path, $json);
    test()->call('PUT', 'http://control.uwh.test'.$path, [], [], [], collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all()
        + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $json)->assertOk();
}

/** The customer pays its first invoice by card, as its cell asks HQ. */
function customerPays(string $groupId, int $seats = 5): HqInvoice
{
    app(CustomerAccount::class)->subscribe($groupId, Package::query()->where('key', 'starter')->value('id'), 1, 'trial', Carbon::parse('2027-03-16'));
    $call = function (string $path, array $body) use ($groupId): TestResponse {
        $path = "/internal/v1/billing/groups/{$groupId}{$path}";
        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return test()->call('POST', 'http://control.uwh.test'.$path, [], [], [], collect(RequestSignature::headers('za-1', test()->cellSecret, 'POST', $path, $json))
            ->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all() + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $json);
    };
    $url = $call('/checkout', ['package' => 'starter', 'seats' => $seats, 'method' => 'card', 'email' => 'owner@mzansi.example', 'billing_name' => 'Mzansi Plumbing',
        'return_url' => 'https://mzansi-'.substr($groupId, -6).'.uwh.test/settings/plan'])->assertOk()->json('data.url');
    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $q);
    $call('/confirm', ['reference' => $q['reference']])->assertOk()->assertJsonPath('data.status', 'paid');

    return HqInvoice::query()->findOrFail($q['reference']);
}

it('lets a partner sign in, invite a customer who signs up, and be credited when they pay', function (): void {
    asHq();
    $partner = hqCall('POST', 'partners', ['name' => 'Ekasi iT Solutions', 'contact_name' => 'Sipho Ndlovu', 'email' => 'sipho@ekasi.example'])->assertCreated()->json('data');
    expect($partner)->toMatchArray(['code' => 'EKASIITS', 'commission_percent' => 20, 'commission_months' => 12])
        ->and($partner['link'])->toBe('https://app.uwh.test/sign-up?ref=EKASIITS');

    // Sign in with an emailed link (once).
    test()->flushSession();
    app('auth')->forgetGuards();
    partnerPortal('POST', 'sign-in/link', ['email' => 'Sipho@Ekasi.example'])->assertStatus(202);
    parse_str((string) parse_url(partnerMailUrl('sipho@ekasi.example', 'sign-in'), PHP_URL_QUERY), $q);
    partnerPortal('POST', 'sign-in', ['token' => $q['token']])->assertOk()->assertJsonPath('data.partner.name', 'Ekasi iT Solutions');
    partnerPortal('GET', 'me')->assertOk()->assertJsonPath('data.balance', 0);

    // Invite a business: they get the sign-up link with a code for this invitation.
    partnerPortal('POST', 'invitations', ['customer_name' => 'Mzansi Plumbing', 'email' => 'owner@mzansi.example', 'note' => 'As discussed on Tuesday.'])->assertCreated()
        ->assertJsonPath('data.customers.0.stage', 'invited');
    partnerPortal('POST', 'invitations', ['customer_name' => 'Mzansi Plumbing', 'email' => 'owner@mzansi.example'])->assertUnprocessable();
    $invite = partnerMailUrl('owner@mzansi.example', 'invite');
    expect($invite)->toStartWith('https://app.uwh.test/sign-up?ref=EKASIITS-');
    parse_str((string) parse_url($invite, PHP_URL_QUERY), $r);

    // They sign up with it; their cell reports the new workspace.
    $group = (string) Str::uuid7();
    cellReports($group, $r['ref']);
    $customers = partnerPortal('GET', 'me')->json('data.customers');
    expect($customers)->toHaveCount(1)->and($customers[0])->toMatchArray(['name' => 'Mzansi Plumbing', 'stage' => 'trial', 'email' => 'owner@mzansi.example']);

    // They pay: the partner earns 20% of the invoice before VAT, and hears about it.
    $invoice = customerPays($group);
    $me = partnerPortal('GET', 'me')->json('data');
    expect($me['earned'])->toBe(intdiv($invoice->subtotal_minor * 20, 100))->and($me['balance'])->toBe($me['earned'])
        ->and($me['customers'][0])->toMatchArray(['stage' => 'paying', 'earning_until' => '2028-03-02'])
        ->and($me['ledger'][0])->toMatchArray(['kind' => 'commission', 'customer' => 'Mzansi Plumbing']);
    expect(partnerMailUrl('sipho@ekasi.example', 'credited'))->toBe('https://partners.uwh.test/');

    // HQ records the payout; the balance drops.
    asHq();
    hqCall('POST', "partners/{$partner['id']}/payouts", ['amount' => $me['earned'] + 1, 'note' => 'EFT March'])->assertUnprocessable();
    hqCall('POST', "partners/{$partner['id']}/payouts", ['amount' => $me['earned'], 'note' => 'EFT March'])->assertCreated()->assertJsonPath('data.balance', 0)->assertJsonPath('data.paid_out', $me['earned']);
    expect(collect(hqCall('GET', 'partners')->json('data'))->firstWhere('id', $partner['id']))->toMatchArray(['customers' => 1, 'paying' => 1]);
});

it('credits the general link too, once per invoice, only for the commission months and while active', function (): void {
    asHq();
    $partner = hqCall('POST', 'partners', ['name' => 'Julocode', 'contact_name' => 'Thandi', 'email' => 'thandi@julocode.example', 'code' => 'JULO', 'commission_months' => 1])->assertCreated()->json('data');
    $group = (string) Str::uuid7();
    cellReports($group, 'JULO');
    $invoice = customerPays($group);
    expect((int) PartnerLedger::query()->where('partner_id', $partner['id'])->sum('amount_minor'))->toBe(intdiv($invoice->subtotal_minor * 20, 100));
    // The same invoice never earns twice.
    app(PartnerCommissions::class)->invoicePaid($invoice);
    expect(PartnerLedger::query()->where('invoice_id', $invoice->id)->count())->toBe(1);

    // After the commission months, renewals earn nothing.
    $later = $invoice->replicate(['seq', 'number']);
    $later->forceFill(['id' => (string) Str::uuid7(), 'kind' => 'renewal', 'paid_at' => now()->addMonths(2)])->save();
    expect(app(PartnerCommissions::class)->invoicePaid($later))->toBe(0);

    // A paused partner earns nothing, and can't sign in.
    hqCall('PATCH', "partners/{$partner['id']}", ['status' => 'paused'])->assertOk();
    $renewal = $invoice->replicate(['seq', 'number']);
    $renewal->forceFill(['id' => (string) Str::uuid7(), 'kind' => 'renewal', 'paid_at' => now()])->save();
    expect(app(PartnerCommissions::class)->invoicePaid($renewal))->toBe(0);
});

it('keeps the first referral, ignores unknown codes, and never says whether an address is a partner', function (): void {
    asHq();
    hqCall('POST', 'partners', ['name' => 'Ekasi', 'contact_name' => 'Sipho', 'email' => 'sipho@ekasi.example', 'code' => 'EKASI'])->assertCreated();
    hqCall('POST', 'partners', ['name' => 'Other', 'contact_name' => 'O', 'email' => 'o@other.example', 'code' => 'EKASI'])->assertUnprocessable();
    $group = (string) Str::uuid7();
    cellReports($group, 'NOPE1');
    cellReports($group, 'EKASI'); // a later sync can't change the referral
    expect(hqCall('GET', 'partners')->json('data.0.customers'))->toBe(0);

    test()->flushSession();
    app('auth')->forgetGuards();
    partnerPortal('POST', 'sign-in/link', ['email' => 'nobody@nowhere.example'])->assertStatus(202);
    Notification::assertNothingSentTo(new AnonymousNotifiable);
    partnerPortal('POST', 'sign-in', ['token' => str_repeat('a', 48)])->assertUnprocessable();
    partnerPortal('GET', 'me')->assertUnauthorized();

    // A used link doesn't work twice, and a partner can't reach HQ.
    partnerPortal('POST', 'sign-in/link', ['email' => 'sipho@ekasi.example'])->assertStatus(202);
    parse_str((string) parse_url(partnerMailUrl('sipho@ekasi.example', 'sign-in'), PHP_URL_QUERY), $q);
    partnerPortal('POST', 'sign-in', ['token' => $q['token']])->assertOk();
    hqCall('GET', 'partners')->assertUnauthorized();
    test()->flushSession();
    app('auth')->forgetGuards();
    partnerPortal('POST', 'sign-in', ['token' => $q['token']])->assertUnprocessable();
});

it('only lets finance, admins and owners manage partners', function (): void {
    $support = HqStaff::create(['name' => 'Support Person', 'email' => 'support@uwh.example', 'password' => 'a-very-long-hq-password', 'role' => 'support']);
    $support->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in', ['email' => 'support@uwh.example', 'password' => 'a-very-long-hq-password', 'code' => totp((string) $support->two_factor_secret)])->assertOk();
    hqCall('GET', 'partners')->assertOk();
    hqCall('POST', 'partners', ['name' => 'X', 'contact_name' => 'Y', 'email' => 'x@y.example'])->assertForbidden();
});
