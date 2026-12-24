<?php

declare(strict_types=1);

use App\Modules\Credits\Contracts\WhatsAppCredits;
use App\Modules\Credits\Models\Entry;
use App\Modules\Credits\Models\Wallet;
use App\Modules\Credits\Notifications\CreditLow;
use App\Support\Features\FeatureFlags;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 29D (ADR-0077): WhatsApp credit in rand for each company. Charged
 * as Meta bills (per delivered message, by category, 1,000 free service
 * replies a month per number), cost shown before sending, alerts, automatic
 * top-up, moving credit and a monthly statement.
 */
beforeEach(function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-02-10 09:00', 'Africa/Johannesburg'));
    config(['uwh.inbox.whatsapp.app_secret' => 'meta-app-secret']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    FeatureFlags::activateForGroup(FeatureFlags::WHATSAPP_CREDITS, $this->ws->group->id);
    $this->hq = [];
    Http::fake(function (Request $r) {
        $url = $r->url();
        if (str_contains($url, 'control.uwh.test/internal/v1/billing/')) {
            $this->hq[] = $r;

            return Http::response(['data' => $r['automatic'] ?? false ? ['done' => true] : ['url' => 'https://checkout.paystack.com/topup']]);
        }

        return match (true) {
            str_contains($url, '/1234567890?') => Http::response(['display_phone_number' => '+27 82 555 0101', 'verified_name' => 'Ekasi iT']),
            str_ends_with($url, '/9876543210/subscribed_apps') => Http::response(['success' => true]),
            default => Http::response(['error' => ['message' => 'unexpected '.$url]], 500),
        };
    });
    actAs($this->ws, $this->ws->owner);
    api('POST', 'inbox/mailboxes/whatsapp', ['company_id' => $this->ekasi, 'name' => 'WhatsApp', 'phone_number_id' => '1234567890', 'account_id' => '9876543210',
        'access_token' => 'EAAG-system-user-token-0123456789'])->assertCreated();
});

afterEach(fn () => Carbon::setTestNow());

/** HQ confirms a paid top-up, split between wallets. */
function creditTopUp(string $reference, array $split): TestResponse
{
    return fromControlPlane('PUT', '/internal/v1/groups/'.test()->ws->group->id.'/credits/topups/'.$reference, ['split' => $split]);
}

/** Meta reports a status with its pricing for a message we sent. */
function pricedStatus(string $id, string $category, bool $billable = true, string $status = 'delivered', string $to = '27821234567'): TestResponse
{
    $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '9876543210', 'changes' => [['field' => 'messages', 'value' => [
        'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '27825550101', 'phone_number_id' => '1234567890'],
        'statuses' => [['id' => $id, 'status' => $status, 'timestamp' => (string) time(), 'recipient_id' => $to,
            'pricing' => ['billable' => $billable, 'pricing_model' => 'PMP', 'category' => $category]]],
    ]]]]]], JSON_THROW_ON_ERROR);

    return test()->call('POST', test()->ws->url('whatsapp/webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'meta-app-secret')], $body);
}

function ekasiBalance(): int
{
    return test()->ws->within(fn () => (int) Wallet::query()->where('company_id', test()->ekasi)->value('balance_minor'));
}

it('adds paid credit to each company once, and shows every wallet to the owner', function (): void {
    creditTopUp('inv-1', [$this->ekasi => 30000, $this->julo => 20000])->assertOk();
    creditTopUp('inv-1', [$this->ekasi => 30000, $this->julo => 20000])->assertOk(); // HQ retried: added once

    $o = api('GET', 'credits')->assertOk()->json('data');
    expect($o['enabled'])->toBeTrue()->and($o['can_manage'])->toBeTrue()
        ->and(collect($o['wallets'])->pluck('balance', 'name')->all())->toBe(['Group inbox' => 0, 'Ekasi iT Solutions' => 30000, 'Gatsheni Holdings' => 0, 'Julocode' => 20000])
        ->and($o['rates']['ZA'])->toBe(['marketing' => 85, 'utility' => 22, 'authentication' => 22, 'service' => 22]);
});

it('charges once per delivered message by Meta’s category, with free service replies and the other country rate', function (): void {
    creditTopUp('inv-1', [$this->ekasi => 10000])->assertOk();
    pricedStatus('wamid.A', 'marketing', status: 'sent')->assertOk();
    pricedStatus('wamid.A', 'marketing')->assertOk(); // sent, then delivered: one charge
    pricedStatus('wamid.B', 'utility', to: '447700900123')->assertOk();
    pricedStatus('wamid.C', 'service')->assertOk(); // inside the 1,000 free
    pricedStatus('wamid.D', 'marketing', billable: false)->assertOk(); // Meta says free

    expect(ekasiBalance())->toBe(10000 - 85 - 35);
    $this->ws->within(fn () => expect(Entry::query()->where('kind', 'free')->count())->toBe(2));
    $o = api('GET', 'credits')->json('data');
    expect(collect($o['wallets'])->firstWhere('name', 'Ekasi iT Solutions')['usage']['marketing'])->toBe(['messages' => 2, 'spent' => 85])
        ->and($o['free_service'])->toBe([['phone_number_id' => '1234567890', 'used' => 1, 'of' => 1000]]);
});

it('charges service replies once the 1,000 free this month are used', function (): void {
    config(['uwh.credits.free_service_per_number' => 2]);
    creditTopUp('inv-1', [$this->ekasi => 10000]);
    foreach (['s1', 's2', 's3'] as $id) {
        pricedStatus($id, 'service');
    }
    expect(ekasiBalance())->toBe(10000 - 22);
});

it('charges nothing when Meta bills the customer’s own card', function (): void {
    FeatureFlags::deactivateForGroup(FeatureFlags::WHATSAPP_CREDITS, $this->ws->group->id);
    pricedStatus('wamid.A', 'marketing')->assertOk();
    $this->ws->within(fn () => expect(Entry::query()->count())->toBe(0));
    $this->ws->within(fn () => app(WhatsAppCredits::class)->assertCanSendTemplate($this->ekasi, '+27821234567')); // never stops a send
    expect(api('POST', 'credits/estimate', ['company_id' => $this->ekasi, 'category' => 'marketing', 'count' => 2])->json('data.sentence'))->toEndWith('Meta bills your own card for it.');
});

it('stops a template it can’t pay for, with a plain way out, and never stops service replies', function (): void {
    $this->ws->within(function (): void {
        expect(fn () => app(WhatsAppCredits::class)->assertCanSendTemplate($this->ekasi, '+27821234567'))
            ->toThrow(ProblemException::class, 'There isn’t enough WhatsApp credit for Ekasi iT Solutions to send this. Top up under Settings, then WhatsApp credit; it takes a minute.');
    });
    pricedStatus('wamid.S', 'service', to: '27821234567')->assertOk(); // free reply: fine at zero
    creditTopUp('inv-1', [$this->ekasi => 100]);
    $this->ws->within(fn () => app(WhatsAppCredits::class)->assertCanSendTemplate($this->ekasi, '+27821234567'));
});

it('shows the cost before sending', function (): void {
    creditTopUp('inv-1', [$this->ekasi => 50000]);
    expect(api('POST', 'credits/estimate', ['company_id' => $this->ekasi, 'category' => 'marketing', 'count' => 240])->assertOk()->json('data'))
        ->toMatchArray(['messages' => 240, 'cost' => 20400, 'enough' => true, 'sentence' => 'This costs about R204 for 240 people. You have R500.']);
    expect(api('POST', 'credits/estimate', ['company_id' => $this->ekasi, 'category' => 'utility', 'phones' => ['+27821234567', '+447700900123']])->json('data.cost'))->toBe(22 + 35)
        ->and(api('POST', 'credits/estimate', ['company_id' => $this->ekasi, 'category' => 'service', 'count' => 5])->json('data.sentence'))->toStartWith('Sending to 5 people is free');
});

it('alerts once when credit runs low and tops up by itself with the saved card', function (): void {
    creditTopUp('inv-1', [$this->ekasi => 5050]);
    $wallet = $this->ws->within(fn () => Wallet::query()->where('company_id', $this->ekasi)->sole());
    api('PUT', "credits/wallets/{$wallet->id}/settings", ['low_alert' => 5000, 'auto_topup' => 5000])->assertUnprocessable()->assertJsonValidationErrors(['auto_topup']);
    api('PUT', "credits/wallets/{$wallet->id}/settings", ['low_alert' => 5000, 'auto_topup' => 20000])->assertOk();

    pricedStatus('wamid.A', 'marketing');
    pricedStatus('wamid.B', 'marketing');
    Notification::assertSentToTimes($this->ws->owner, CreditLow::class, 1);
    $auto = collect($this->hq)->first(fn ($r) => str_ends_with($r->url(), '/topup'));
    expect($auto['automatic'])->toBeTrue()->and($auto['split'])->toBe([$this->ekasi => 20000])
        ->and($auto['return_url'])->toBe('https://'.$this->ws->host().'/settings/credits');
});

it('tops up through billing with VAT on the invoice, split between companies', function (): void {
    api('POST', 'credits/topup', ['split' => [$this->ekasi => 5000]])->assertUnprocessable(); // under the minimum
    api('POST', 'credits/topup', ['split' => [$this->ekasi => 30000, $this->julo => 20000, 'not-a-company' => 99]])->assertOk()->assertJsonPath('data.url', 'https://checkout.paystack.com/topup');
    $sent = collect($this->hq)->last();
    expect($sent['split'])->toBe([$this->ekasi => 30000, $this->julo => 20000])->and($sent['automatic'])->toBeFalse();

    actAs($this->ws, $this->ws->addMember('company_admin', 'Ekasi iT Solutions'));
    api('POST', 'credits/topup', ['split' => [$this->ekasi => 30000]])->assertForbidden();
    expect(collect(api('GET', 'credits')->json('data.wallets'))->pluck('name')->all())->toBe(['Ekasi iT Solutions']); // only their company
});

it('moves credit between companies without going below zero, and gives a monthly statement', function (): void {
    creditTopUp('inv-1', [$this->ekasi => 30000]);
    $w = collect(api('GET', 'credits')->json('data.wallets'))->keyBy('name');
    api('POST', 'credits/move', ['from' => $w['Ekasi iT Solutions']['id'], 'to' => $w['Julocode']['id'], 'amount' => 50000])->assertUnprocessable();
    api('POST', 'credits/move', ['from' => $w['Ekasi iT Solutions']['id'], 'to' => $w['Julocode']['id'], 'amount' => 10000])->assertOk();
    pricedStatus('wamid.A', 'marketing');

    $s = api('GET', "credits/wallets/{$w['Ekasi iT Solutions']['id']}/statement?month=2027-02")->assertOk()->json('data');
    expect($s)->toMatchArray(['wallet' => 'Ekasi iT Solutions', 'month' => 'February 2027', 'opening' => 0, 'closing' => 19915, 'topups' => 30000, 'moved' => -10000])
        ->and($s['by_category']['marketing'])->toBe(['messages' => 1, 'free' => 0, 'spent' => 85]);
    $csv = api('GET', "credits/wallets/{$w['Ekasi iT Solutions']['id']}/statement?month=2027-02&format=csv")->assertOk()->getContent();
    expect($csv)->toStartWith('When,What,Category,Country,Amount (R),Balance (R)')->toContain('charge,marketing,South Africa,-0.85,199.15');
});

it('keeps each workspace’s credit to itself', function (): void {
    creditTopUp('inv-1', [$this->ekasi => 30000]);
    $other = Workspace::create('Mokoena Attorneys');
    $other->within(function (): void {
        expect(Wallet::query()->count())->toBe(0)->and(Entry::query()->count())->toBe(0);
    });
    $ekasiWallet = $this->ws->within(fn () => Wallet::query()->where('company_id', $this->ekasi)->value('id'));
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "credits/wallets/{$ekasiWallet}/statement?month=2027-02")->assertNotFound();
});
