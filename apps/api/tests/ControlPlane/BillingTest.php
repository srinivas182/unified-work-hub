<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\ControlPlane\Models\DirectoryHost;
use App\Modules\Hq\Jobs\PushAiCredits;
use App\Modules\Hq\Jobs\RecheckCharge;
use App\Modules\Hq\Jobs\RefreshEntitlements;
use App\Modules\Hq\Models\Addon;
use App\Modules\Hq\Models\BillingAccount;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqInvoice;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\PlatformSetting;
use App\Modules\Hq\Models\Subscription;
use App\Modules\Hq\Notifications\BillingNotice;
use App\Modules\Hq\Services\Billing\Billing;
use App\Modules\Hq\Services\Billing\Rewards;
use App\Modules\Hq\Services\CustomerAccount;
use App\Support\Security\RequestSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * Sprint 29C (ADR-0076): paying for a package in rand. First payment on the
 * provider's page, then the saved card or debit order; bigger packages charged
 * for the days left, smaller ones at the next charge; VAT invoices; failed
 * charges retried, fixed from the email, then moved on after the grace days.
 */
beforeEach(function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-02-10 09:00', 'Africa/Johannesburg'));
    $this->cellKey = 'za-1';
    $this->cellSecret = Str::random(64);
    $cell = Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => $this->cellSecret]);
    Cell::create(['key' => 'za-2', 'region' => 'fra1', 'origin_url' => 'https://za-2.example', 'signing_key' => 'other-secret']);
    $this->group = (string) Str::uuid7();
    DirectoryGroup::create(['group_id' => $this->group, 'cell_id' => $cell->id, 'slug' => 'gatsheni', 'status' => 'trial', 'name' => 'Gatsheni Holdings', 'companies' => 3]);
    DirectoryHost::create(['host' => 'gatsheni.uwh.test', 'group_id' => $this->group, 'is_primary' => true]);
    $this->cellCalls = [];
    Http::fake(['za-1.example/*' => function (Request $r) {
        $this->cellCalls[] = $r;

        return Http::response(['status' => 'ok']);
    }]);

    $make = fn (string $key, string $name, int $price, array $modules) => Package::create(['key' => $key, 'version' => 1, 'name' => $name, 'status' => 'published',
        'modules' => $modules, 'features' => [], 'price_per_seat_minor' => $price, 'currency' => 'ZAR', 'min_seats' => 1, 'guests_free' => true, 'limits' => [], 'trial_days' => 14]);
    $this->free = $make('free', 'Free', 0, []);
    $this->starter = $make('starter', 'Starter', 19900, ['desk']);
    $this->growth = $make('growth', 'Growth', 29900, ['desk', 'property']);
    foreach (['signup.trial' => 'on', 'signup.trial_package' => 'growth', 'signup.after_trial_package' => 'free', 'billing.seller_vat_number' => '4123456789', 'billing.seller_address' => '1 Vilakazi St, Soweto'] as $k => $v) {
        PlatformSetting::query()->create(['key' => $k, 'value' => $v]);
    }
    app(CustomerAccount::class)->subscribe($this->group, $this->growth->id, 1, 'trial', Carbon::parse('2027-02-20'));
    $this->details = ['package' => 'starter', 'seats' => 5, 'method' => 'card', 'email' => 'muzi@example.co.za', 'billing_name' => 'Gatsheni Holdings (Pty) Ltd',
        'vat_number' => '4987654321', 'address' => '12 Main Rd, Soweto', 'return_url' => 'https://gatsheni.uwh.test/settings/plan'];
});

afterEach(fn () => Carbon::setTestNow());

/** A signed call from a cell to HQ's billing, as the workspace's cell sends it. */
function billingCall(string $method, string $path, array $body = [], ?string $key = null, ?string $secret = null): TestResponse
{
    $path = '/internal/v1/billing/groups/'.test()->group.$path;
    $json = $method === 'GET' ? '' : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $headers = RequestSignature::headers($key ?? test()->cellKey, $secret ?? test()->cellSecret, $method, $path, $json);

    return test()->call($method, 'http://control.uwh.test'.$path, [], [], [],
        collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all() + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $json);
}

/** Pays for Starter for 5 people by test card; returns the paid invoice. */
function subscribeByCard(array $details): HqInvoice
{
    $url = billingCall('POST', '/checkout', $details)->assertOk()->json('data.url');
    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $q);
    billingCall('POST', '/confirm', ['reference' => $q['reference']])->assertOk()->assertJsonPath('data.status', 'paid');

    return HqInvoice::query()->findOrFail($q['reference']);
}

function lastBillingNotice(): BillingNotice
{
    $last = null;
    Notification::assertSentTo(new AnonymousNotifiable, BillingNotice::class, function (BillingNotice $n) use (&$last): bool {
        $last = $n;

        return true;
    });

    return $last;
}

it('shows the packages in rand with VAT, and quotes the first payment', function (): void {
    $s = billingCall('GET', '')->assertOk()->json('data');
    expect($s)->toMatchArray(['status' => 'trial', 'paying' => false, 'methods' => ['card', 'debit_order'], 'vat_registered' => true, 'test_mode' => true])
        ->and(array_column($s['offers'], 'key'))->toBe(['free', 'starter', 'growth']);

    $q = billingCall('POST', '/quote', ['package' => 'starter', 'seats' => 5])->assertOk()->json('data');
    expect($q['today'])->toBe(['subtotal' => 99500, 'vat' => 14925, 'total' => 114425])
        ->and($q['when'])->toBe('now')->and($q['next_charge_on'])->toBe('2027-03-10')
        ->and($q['explain'])->toBe('R 1 144.25 now, then the same on the 10th of each month.');
});

it('subscribes by card in one go: pays, keeps the card, applies the package and emails a VAT invoice', function (): void {
    $invoice = subscribeByCard($this->details);

    expect($invoice)->toMatchArray(['status' => 'paid', 'kind' => 'first', 'total_minor' => 114425])
        ->and($invoice->number)->toBe('UWH-2027-000001');
    $sub = Subscription::query()->where('group_id', $this->group)->sole();
    expect($sub->status)->toBe('active')->and($sub->package_id)->toBe($this->starter->id)->and($sub->seats)->toBe(5)
        ->and($sub->next_charge_on?->toDateString())->toBe('2027-03-10');
    expect(BillingAccount::query()->find($this->group)->card_label)->toBe('Test card •••• 4242, expires 12/30');
    $push = collect($this->cellCalls)->last(fn ($c) => str_ends_with($c->url(), '/entitlements'));
    expect($push['status'])->toBe('active')->and($push['package']['key'])->toBe('starter');

    $mail = lastBillingNotice();
    expect($mail->kind)->toBe('paid')->and($mail->pdf)->toStartWith('%PDF')
        ->and($mail->toMail(new AnonymousNotifiable)->rawAttachments[0]['name'])->toBe('UWH-2027-000001.pdf');

    // Confirming again changes nothing; the summary shows the next charge and the invoice.
    billingCall('POST', '/confirm', ['reference' => $invoice->id])->assertJsonPath('data.status', 'paid');
    $s = billingCall('GET', '')->json('data');
    expect($s['next_charge'])->toBe(['on' => '2027-03-10', 'rewards_off' => 0, 'subtotal' => 99500, 'vat' => 14925, 'total' => 114425])
        ->and($s['method'])->toBe(['kind' => 'card', 'label' => 'Test card •••• 4242, expires 12/30'])
        ->and($s['invoices'][0])->toMatchArray(['number' => 'UWH-2027-000001', 'status' => 'paid', 'total' => 114425]);
    expect(base64_decode((string) billingCall('GET', "/invoices/{$invoice->id}/pdf")->assertOk()->json('data.pdf')))->toStartWith('%PDF');
});

it('only answers the workspace’s own cell and only sends the owner back to their workspace', function (): void {
    billingCall('GET', '', key: 'za-2', secret: 'other-secret')->assertStatus(409);
    billingCall('POST', '/checkout', [...$this->details, 'return_url' => 'https://evil.example/steal'])->assertUnprocessable()->assertJsonValidationErrors(['return_url']);
    billingCall('POST', '/checkout', [...$this->details, 'vat_number' => '123'])->assertJsonValidationErrors(['vat_number']);
    billingCall('POST', '/checkout', [...$this->details, 'package' => 'nope'])->assertUnprocessable();
});

it('charges a bigger package for the days left to the saved card, and leaves a smaller one for the next charge', function (): void {
    subscribeByCard($this->details);
    Carbon::setTestNow(Carbon::parse('2027-02-24 09:00', 'Africa/Johannesburg'));

    // Growth for 5: (R 1 495 - R 995) × 14 of 28 days = R 250 + VAT, charged at once.
    $q = billingCall('POST', '/quote', ['package' => 'growth', 'seats' => 5])->json('data');
    expect($q['today'])->toBe(['subtotal' => 25000, 'vat' => 3750, 'total' => 28750])
        ->and($q['explain'])->toBe('R 287.50 now for the 14 days left, then R 1 719.25 a month from 10 Mar.');
    billingCall('POST', '/checkout', [...$this->details, 'package' => 'growth'])->assertOk()->assertJsonPath('data.done', true);
    $sub = Subscription::query()->where('group_id', $this->group)->sole();
    expect($sub->package_id)->toBe($this->growth->id)->and($sub->next_charge_on?->toDateString())->toBe('2027-03-10')
        ->and(HqInvoice::query()->where('kind', 'change')->sole()->status)->toBe('paid');

    // Back to Starter for 3: nothing now, from the next charge.
    billingCall('POST', '/checkout', [...$this->details, 'seats' => 3])->assertOk()->assertJsonPath('data.done', true)
        ->assertJsonPath('data.message', 'Nothing to pay now. From 10 Mar: Starter for 3 people, R 686.55 a month.');
    expect(billingCall('GET', '')->json('data.pending'))->toBe(['package' => 'Starter', 'seats' => 3, 'on' => '2027-03-10'])
        ->and(Subscription::query()->sole()->package_id)->toBe($this->growth->id);

    // The monthly charge applies it.
    Carbon::setTestNow(Carbon::parse('2027-03-10 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing')->expectsOutput('Charged 1, retried 0, ended 0.')->assertSuccessful();
    $this->artisan('hq:billing')->expectsOutput('Charged 0, retried 0, ended 0.'); // never twice
    $sub->refresh();
    expect($sub->package_id)->toBe($this->starter->id)->and($sub->seats)->toBe(3)->and($sub->next_charge_on?->toDateString())->toBe('2027-04-10')
        ->and(HqInvoice::query()->where('kind', 'renewal')->sole()->total_minor)->toBe(68655);
});

it('retries a failed charge, offers a debit order, and recovers when the owner pays with another card', function (): void {
    subscribeByCard($this->details);
    BillingAccount::query()->find($this->group)->forceFill(['card_token' => 'test-card-decline'])->save();

    Carbon::setTestNow(Carbon::parse('2027-03-10 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing')->expectsOutput('Charged 1, retried 0, ended 0.');
    $sub = Subscription::query()->sole();
    expect($sub->status)->toBe('past_due')->and($sub->past_due_since?->toDateString())->toBe('2027-03-10');
    $owing = HqInvoice::query()->where('kind', 'renewal')->sole();
    expect($owing->attempts)->toBe(1)->and($owing->next_attempt_on?->toDateString())->toBe('2027-03-11');
    $mail = lastBillingNotice();
    expect($mail->kind)->toBe('failed')->and($mail->offerDebitOrder)->toBeFalse()->and($mail->nextTry)->toBe('2027-03-11')
        ->and($mail->toMail(new AnonymousNotifiable)->actionUrl)->toBe('https://gatsheni.uwh.test/settings/plan?pay=card');
    expect(collect($this->cellCalls)->last(fn ($c) => str_ends_with($c->url(), '/entitlements'))['status'])->toBe('past_due');

    // Second try fails too: now the email offers a debit order.
    Carbon::setTestNow(Carbon::parse('2027-03-11 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing')->expectsOutput('Charged 0, retried 1, ended 0.');
    expect(lastBillingNotice()->offerDebitOrder)->toBeTrue()->and($owing->refresh()->next_attempt_on?->toDateString())->toBe('2027-03-13');
    expect(billingCall('GET', '')->json('data.owing'))->toMatchArray(['number' => $owing->number, 'attempts' => 2, 'since' => '2027-03-10']);

    // The owner taps "Pay with another card" in the email: paid, back to normal, no support call.
    $url = billingCall('POST', '/payment-method', ['method' => 'card', 'return_url' => 'https://gatsheni.uwh.test/settings/plan'])->assertOk()->json('data.url');
    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $q);
    expect($q['reference'])->toBe($owing->id);
    billingCall('POST', '/confirm', ['reference' => $owing->id])->assertJsonPath('data.status', 'paid');
    $sub->refresh();
    expect($sub->status)->toBe('active')->and($sub->past_due_since)->toBeNull()->and($sub->next_charge_on?->toDateString())->toBe('2027-04-10')
        ->and(billingCall('GET', '')->json('data.owing'))->toBeNull();
});

it('moves an unpaid workspace to the free package after the grace days, keeping its work', function (): void {
    subscribeByCard($this->details);
    BillingAccount::query()->find($this->group)->forceFill(['card_token' => 'test-card-decline'])->save();
    foreach (['2027-03-10', '2027-03-11', '2027-03-13', '2027-03-15'] as $day) {
        Carbon::setTestNow(Carbon::parse("{$day} 06:05", 'Africa/Johannesburg'));
        $this->artisan('hq:billing');
    }
    expect(HqInvoice::query()->where('kind', 'renewal')->sole()->next_attempt_on)->toBeNull();

    Carbon::setTestNow(Carbon::parse('2027-03-24 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing')->expectsOutput('Charged 0, retried 0, ended 1.');
    $sub = Subscription::query()->sole();
    expect($sub->status)->toBe('active')->and($sub->package_id)->toBe($this->free->id)->and($sub->next_charge_on)->toBeNull()
        ->and(HqInvoice::query()->where('kind', 'renewal')->sole()->status)->toBe('void')
        ->and(lastBillingNotice()->kind)->toBe('ended-unpaid');
});

it('stops at the end of the paid month when asked, and can carry on instead', function (): void {
    subscribeByCard($this->details);
    billingCall('POST', '/cancel', ['cancel' => true])->assertOk()->assertJsonPath('data.ends_on', '2027-03-10')->assertJsonPath('data.next_charge', null);
    billingCall('POST', '/cancel', ['cancel' => false])->assertOk()->assertJsonPath('data.ends_on', null);
    billingCall('POST', '/cancel', ['cancel' => true])->assertOk();

    Carbon::setTestNow(Carbon::parse('2027-03-10 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing')->expectsOutput('Charged 0, retried 0, ended 1.');
    expect(Subscription::query()->sole()->package_id)->toBe($this->free->id)->and(HqInvoice::query()->count())->toBe(1)
        ->and(lastBillingNotice()->kind)->toBe('ended');
});

it('saves a new card with a R1 check when nothing is owing, and switches to a debit order', function (): void {
    subscribeByCard($this->details);
    $url = billingCall('POST', '/payment-method', ['method' => 'debit_order', 'return_url' => 'https://gatsheni.uwh.test/settings/plan'])->json('data.url');
    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $q);
    expect($q['reference'])->toStartWith('check-');
    billingCall('POST', '/confirm', ['reference' => $q['reference']])->assertJsonPath('data.message', 'Debit order set up.');
    expect(billingCall('GET', '')->json('data.method'))->toBe(['kind' => 'debit_order', 'label' => 'Test bank •••• 1234']);

    // The next month is collected by debit order.
    Carbon::setTestNow(Carbon::parse('2027-03-10 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing');
    expect(HqInvoice::query()->where('kind', 'renewal')->sole())->toMatchArray(['status' => 'paid', 'method' => 'debit_order']);
});

it('takes live card payments through Paystack, checked with Paystack and its signed webhook', function (): void {
    PlatformSetting::query()->create(['key' => 'billing.mode', 'value' => 'live']);
    $secret = 'sk_'.'test_'.Str::random(20);
    PlatformSetting::query()->create(['key' => 'paystack.secret_key', 'value' => $secret]);
    $paid = false;
    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc']]),
        'api.paystack.co/transaction/verify/*' => function (Request $r) use (&$paid) {
            return Http::response(['data' => $paid
                ? ['status' => 'success', 'amount' => 114425, 'reference' => 'r', 'authorization' => ['authorization_code' => 'AUTH_x', 'reusable' => true, 'brand' => 'visa', 'last4' => '4081', 'exp_month' => '11', 'exp_year' => '2028']]
                : ['status' => 'ongoing', 'amount' => 0]]);
        },
        'za-1.example/*' => Http::response(['status' => 'ok']),
    ]);

    expect(billingCall('GET', '')->json('data.methods'))->toBe(['card']); // debit orders wait for a provider
    billingCall('POST', '/checkout', [...$this->details, 'method' => 'debit_order'])->assertUnprocessable();
    expect(billingCall('POST', '/checkout', $this->details)->json('data.url'))->toBe('https://checkout.paystack.com/abc');
    $invoice = HqInvoice::query()->sole();
    billingCall('POST', '/confirm', ['reference' => $invoice->id])->assertJsonPath('data.status', 'pending');

    $paid = true;
    $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $invoice->id]]);
    $this->call('POST', 'http://control.uwh.test/api/v1/hq/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => 'wrong'], $body)->assertStatus(400);
    $this->call('POST', 'http://control.uwh.test/api/v1/hq/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, $secret)], $body)->assertOk();
    expect($invoice->refresh()->status)->toBe('paid')
        ->and(BillingAccount::query()->find($this->group)->card_label)->toBe('Visa •••• 4081, expires 11/28');
});

it('takes live card payments through Stripe when HQ chooses it, signed webhook, saved card charged later (57F)', function (): void {
    foreach (['billing.mode' => 'live', 'billing.provider' => 'stripe', 'stripe.secret_key' => 'sk_'.'test_'.Str::random(20), 'stripe.webhook_secret' => 'whsec_'.Str::random(24)] as $k => $v) {
        PlatformSetting::query()->create(['key' => $k, 'value' => $v]);
    }
    $whsec = PlatformSetting::query()->findOrFail('stripe.webhook_secret')->value;
    $paid = false;
    $charges = [];
    Http::fake([
        'api.stripe.com/v1/checkout/sessions' => function (Request $r) {
            expect($r['payment_intent_data']['setup_future_usage'])->toBe('off_session')->and($r['line_items'][0]['price_data']['currency'])->toBe('zar');

            return Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1']);
        },
        'api.stripe.com/v1/payment_intents/search*' => function () use (&$paid) {
            return Http::response(['data' => [$paid
                ? ['id' => 'pi_1', 'status' => 'succeeded', 'amount_received' => 114425, 'customer' => 'cus_1', 'payment_method' => 'pm_1']
                : ['id' => 'pi_1', 'status' => 'requires_payment_method', 'amount' => 114425]]]);
        },
        'api.stripe.com/v1/payment_methods/pm_1' => Http::response(['card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2034]]),
        'api.stripe.com/v1/payment_intents' => function (Request $r) use (&$charges) {
            $charges[] = $r->data();

            return Http::response(['id' => 'pi_2', 'status' => 'succeeded', 'amount_received' => (int) $r['amount'], 'customer' => 'cus_1', 'payment_method' => 'pm_1']);
        },
        'za-1.example/*' => Http::response(['status' => 'ok']),
    ]);

    expect(billingCall('POST', '/checkout', $this->details)->json('data.url'))->toBe('https://checkout.stripe.com/c/pay/cs_1');
    $invoice = HqInvoice::query()->sole();

    $paid = true;
    $body = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['client_reference_id' => $invoice->id]]]);
    $t = time();
    $hook = fn (string $sig) => $this->call('POST', 'http://control.uwh.test/api/v1/hq/webhooks/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $sig], $body);
    $hook("t={$t},v1=wrong")->assertStatus(400);
    $hook('t='.($t - 3600).',v1='.hash_hmac('sha256', ($t - 3600).'.'.$body, $whsec))->assertStatus(400); // too old
    $hook("t={$t},v1=".hash_hmac('sha256', $t.'.'.$body, $whsec))->assertOk();
    $account = BillingAccount::query()->find($this->group);
    expect($invoice->refresh()->status)->toBe('paid')
        ->and($account->card_label)->toBe('Visa •••• 4242, expires 12/34')
        ->and($account->provider)->toBe('stripe');

    // The saved card pays the next bill with no one present.
    billingCall('POST', '/checkout', [...$this->details, 'package' => 'growth'])->assertOk()->assertJsonPath('data.done', true);
    expect($charges)->toHaveCount(1)
        ->and($charges[0])->toMatchArray(['customer' => 'cus_1', 'payment_method' => 'pm_1', 'off_session' => 'true', 'currency' => 'zar']);

    // Switching back to Paystack: the Stripe card isn't charged there; the customer pays once on the new page.
    PlatformSetting::query()->findOrFail('billing.provider')->update(['value' => 'paystack']);
    PlatformSetting::query()->create(['key' => 'paystack.secret_key', 'value' => 'sk_'.'test_'.Str::random(20)]);
    Http::fake(['api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/xyz']])]);
    $r = billingCall('POST', '/checkout', [...$this->details, 'package' => 'growth', 'seats' => 20]);
    expect($r->json('data.url'))->toBe('https://checkout.paystack.com/xyz');
});

it('sells WhatsApp credit with VAT on the invoice and adds it in the cell, split between companies (Sprint 29D)', function (): void {
    $a = (string) Str::uuid7();
    $b = (string) Str::uuid7();
    $back = 'https://gatsheni.uwh.test/settings/credits';
    billingCall('POST', '/topup', ['split' => [$a => 30000], 'automatic' => false, 'return_url' => $back])->assertStatus(409); // no billing details yet

    subscribeByCard($this->details);
    $this->cellCalls = [];
    billingCall('POST', '/topup', ['split' => [$a => 30000, $b => 20000], 'automatic' => false, 'return_url' => $back])->assertOk()
        ->assertJsonPath('data.done', true)->assertJsonPath('data.message', 'Added R 500.00 of WhatsApp credit. The invoice is on its way to muzi@example.co.za.');
    $invoice = HqInvoice::query()->where('kind', 'credit')->sole();
    expect($invoice)->toMatchArray(['status' => 'paid', 'subtotal_minor' => 50000, 'vat_minor' => 7500, 'total_minor' => 57500]);
    $push = collect($this->cellCalls)->first(fn ($c) => str_contains($c->url(), '/credits/topups/'));
    expect($push->url())->toEndWith("/credits/topups/{$invoice->id}")->and($push['split'])->toBe([$a => 30000, $b => 20000]);

    // An automatic top-up never sends anyone to a payment page.
    BillingAccount::query()->find($this->group)->forceFill(['card_token' => 'test-card-decline'])->save();
    billingCall('POST', '/topup', ['split' => [$a => 20000], 'automatic' => true, 'return_url' => $back])->assertOk()->assertJsonPath('data.failed', true);
    expect(HqInvoice::query()->where('kind', 'credit')->latest('seq')->first()->status)->toBe('void');
});

it('takes rewards off the next renewal on their own, settles a fully covered one without the card, and gives them back if unpaid (Sprint 30D)', function (): void {
    subscribeByCard($this->details); // Starter for 5: R995 a month before VAT
    $rewards = app(Rewards::class);
    $idea = HqFeedback::create(['id' => (string) Str::uuid7(), 'group_id' => $this->group, 'cell' => 'za-1', 'kind' => 'idea', 'title' => 'Voice notes on jobs', 'votes' => 3, 'status' => 'planned']);
    $bug = HqFeedback::create(['id' => (string) Str::uuid7(), 'group_id' => $this->group, 'cell' => 'za-1', 'kind' => 'issue', 'title' => 'Board slow on phones', 'votes' => 1, 'status' => 'new']);
    expect($rewards->earn($idea))->toBe(10000)
        ->and($rewards->earn($idea->fresh()))->toBeNull() // once per idea
        ->and($rewards->earn($bug))->toBeNull(); // a new issue isn't confirmed yet
    $bug->forceFill(['status' => 'working'])->save();
    expect($rewards->earn($bug))->toBe(5000)->and($rewards->balance($this->group))->toBe(15000);
    expect(billingCall('GET', '')->json('data.next_charge'))->toMatchArray(['rewards_off' => 15000, 'subtotal' => 84500])
        ->and(billingCall('GET', '')->json('data.rewards'))->toMatchArray(['balance' => 15000, 'idea' => 10000, 'bug' => 5000]);

    Carbon::setTestNow(Carbon::parse('2027-03-10 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing')->expectsOutput('Charged 1, retried 0, ended 0.');
    $renewal = HqInvoice::query()->where('kind', 'renewal')->sole();
    expect($renewal->status)->toBe('paid')->and($renewal->subtotal_minor)->toBe(84500)
        ->and(collect($renewal->lines)->last())->toMatchArray(['amount_minor' => -15000, 'description' => 'Rewards: thank you for your ideas and bug reports'])
        ->and($rewards->balance($this->group))->toBe(0);

    // Goodwill bigger than the bill: the April invoice is covered in full, no card charged, rest carried over.
    $rewards->goodwill($this->group, 120000, 'Found a security bug', (string) Str::uuid7());
    BillingAccount::query()->find($this->group)->forceFill(['card_token' => 'test-card-decline'])->save();
    Carbon::setTestNow(Carbon::parse('2027-04-10 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing')->expectsOutput('Charged 1, retried 0, ended 0.');
    $april = HqInvoice::query()->where('kind', 'renewal')->latest('seq')->first();
    expect($april?->status)->toBe('paid')->and($april?->total_minor)->toBe(0)->and($april?->provider_ref)->toBe('rewards')
        ->and($rewards->balance($this->group))->toBe(120000 - 99500)
        ->and(Subscription::query()->sole()->status)->toBe('active');

    // May fails and runs past the grace days: the rewards it used come back.
    foreach (['2027-05-10', '2027-05-11', '2027-05-13', '2027-05-15', '2027-05-24'] as $day) {
        Carbon::setTestNow(Carbon::parse("{$day} 06:05", 'Africa/Johannesburg'));
        $this->artisan('hq:billing');
    }
    expect(HqInvoice::query()->where('kind', 'renewal')->latest('seq')->first()?->status)->toBe('void')
        ->and($rewards->balance($this->group))->toBe(120000 - 99500);
});

it('caps rewards per workspace a month and gives none to an idea merged into another', function (): void {
    PlatformSetting::query()->create(['key' => 'rewards.monthly_cap', 'value' => '2']);
    $rewards = app(Rewards::class);
    $make = fn (string $title, ?string $into = null) => HqFeedback::create(['id' => (string) Str::uuid7(), 'group_id' => $this->group, 'cell' => 'za-1', 'kind' => 'idea', 'title' => $title, 'votes' => 1, 'status' => 'planned', 'merged_into' => $into]);
    $kept = $make('Voice notes');
    expect($rewards->earn($make('Voice memo on a job', $kept->id)))->toBeNull()
        ->and($rewards->earn($kept))->toBe(10000)
        ->and($rewards->earn($make('Dark mode')))->toBe(10000)
        ->and($rewards->earn($make('Print job cards')))->toBeNull();
    Carbon::setTestNow(Carbon::parse('2027-03-01 09:00', 'Africa/Johannesburg'));
    expect($rewards->earn($make('Offline photos')))->toBe(10000);
});

/** Sprint 57H: the three sample add-ons, on sale. */
function sampleAddons(): void
{
    foreach ([['payroll', 'Payroll', 'per_person', 3900, 'payroll'], ['priority-support', 'Priority support', 'flat', 49900, null], ['desk-extra', 'Desk', 'per_person', 1000, 'desk'], ['old', 'Old', 'flat', 100, null]] as [$k, $n, $p, $price, $m]) {
        Addon::create(['key' => $k, 'name' => $n, 'pricing' => $p, 'price_minor' => $price, 'currency' => 'ZAR', 'module' => $m, 'status' => $k === 'old' ? 'retired' : 'published']);
    }
}

it('adds an add-on on a trial for free, then bills it with the package and at each renewal; removing waits for the next charge (57H)', function (): void {
    sampleAddons();
    $s = billingCall('GET', '')->assertOk()->json('data');
    expect(collect($s['addons'])->pluck('key')->all())->toBe(['desk-extra', 'payroll', 'priority-support']) // retired ones aren't offered
        ->and(collect($s['addons'])->firstWhere('key', 'desk-extra')['included'])->toBeTrue(); // Growth (the trial) has the desk

    // Already in the package; not on sale.
    billingCall('POST', '/addons', ['key' => 'desk-extra', 'return_url' => $this->details['return_url']])->assertStatus(409);
    billingCall('POST', '/addons', ['key' => 'old', 'return_url' => $this->details['return_url']])->assertNotFound();

    // On a trial: on straight away, nothing to pay yet; payroll switches on in the workspace.
    billingCall('POST', '/addons', ['key' => 'payroll', 'return_url' => $this->details['return_url']])->assertOk()->assertJsonPath('data.done', true);
    $push = collect($this->cellCalls)->last(fn ($c) => str_ends_with($c->url(), '/entitlements'));
    expect($push['modules'])->toContain('payroll')->toContain('property');
    expect(HqInvoice::query()->count())->toBe(0);

    // The first payment: Starter for 5 plus payroll for 5.
    $invoice = subscribeByCard($this->details);
    expect(array_column($invoice->lines, 'amount_minor'))->toBe([99500, 19500])
        ->and($invoice->lines[1]['description'])->toBe('Add-on: Payroll for 5 people, 10 Feb to 9 Mar 2027')
        ->and($invoice->subtotal_minor)->toBe(119000);
    expect(billingCall('GET', '')->json('data.monthly.subtotal'))->toBe(119000);

    // Removing while paying: kept until the next charge, then off the bill and out of the workspace.
    billingCall('POST', '/addons/remove', ['key' => 'payroll'])->assertOk()->assertJsonPath('data.message', 'Payroll stays until 10 Mar, then it’s off your bill.');
    expect(billingCall('GET', '')->json('data.next_charge.subtotal'))->toBe(99500);
    Carbon::setTestNow(Carbon::parse('2027-03-10 06:00', 'Africa/Johannesburg'));
    $this->artisan('hq:billing')->assertSuccessful();
    $renewal = HqInvoice::query()->where('kind', 'renewal')->sole();
    expect(array_column($renewal->lines, 'amount_minor'))->toBe([99500]);
    $push = collect($this->cellCalls)->last(fn ($c) => str_ends_with($c->url(), '/entitlements'));
    expect($push['modules'])->not->toContain('payroll');
});

it('charges the saved card for the days left when a paying customer adds an add-on (57H)', function (): void {
    sampleAddons();
    subscribeByCard($this->details); // 10 Feb, next charge 10 Mar
    Carbon::setTestNow(Carbon::parse('2027-02-24 09:00', 'Africa/Johannesburg')); // 14 of 28 days left

    $r = billingCall('POST', '/addons', ['key' => 'priority-support', 'quantity' => 1, 'return_url' => $this->details['return_url']])->assertOk()->json('data');
    expect($r['done'])->toBeTrue();
    $inv = HqInvoice::query()->where('kind', 'addon')->sole();
    expect($inv->status)->toBe('paid')->and($inv->subtotal_minor)->toBe(24950) // half of R499
        ->and($inv->lines[0]['description'])->toBe('Add-on: Priority support, 14 days (24 Feb to 9 Mar 2027)');
    expect(collect(billingCall('GET', '')->json('data.addons'))->firstWhere('key', 'priority-support')['active'])->toBeTrue();

    // At the renewal it's a normal line.
    Carbon::setTestNow(Carbon::parse('2027-03-10 06:00', 'Africa/Johannesburg'));
    $this->artisan('hq:billing')->assertSuccessful();
    expect(array_column(HqInvoice::query()->where('kind', 'renewal')->sole()->lines, 'amount_minor'))->toBe([99500, 49900]);

    // Another workspace's cell can't add or remove add-ons for this one.
    billingCall('POST', '/addons/remove', ['key' => 'priority-support'], 'za-2', 'other-secret')->assertStatus(409);
});

it('sends the owner back to any of the workspace’s own addresses, even when none is marked main, and never elsewhere', function (): void {
    DirectoryHost::query()->where('group_id', $this->group)->update(['is_primary' => false]);
    DirectoryHost::create(['host' => 'gatsheni.co.za', 'group_id' => $this->group, 'is_primary' => false]);
    billingCall('POST', '/checkout', $this->details)->assertOk(); // gatsheni.uwh.test
    billingCall('POST', '/checkout', [...$this->details, 'return_url' => 'https://gatsheni.co.za/settings/plan'])->assertOk();
    billingCall('POST', '/checkout', [...$this->details, 'return_url' => 'https://evil.example/settings/plan'])->assertUnprocessable()->assertJsonPath('errors.return_url.0', 'That return address isn’t this workspace.');
});

it('confirms a test payment when the cache hands the amount back as text, as Redis does (1 Jan 2027)', function (): void {
    $url = billingCall('POST', '/checkout', $this->details)->json('data.url');
    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $q);
    Cache::put('test-payment:'.$q['reference'], (string) Cache::get('test-payment:'.$q['reference']), 3600); // "488800", not 488800
    billingCall('POST', '/confirm', ['reference' => $q['reference']])->assertOk()->assertJsonPath('data.status', 'paid');
});

it('switches an add-on’s part of the hub on in the background, so adding answers straight away', function (): void {
    sampleAddons();
    Queue::fake();
    $pushes = fn () => collect($this->cellCalls)->filter(fn ($c) => str_ends_with($c->url(), '/entitlements'))->count();
    $before = $pushes();
    billingCall('POST', '/addons', ['key' => 'payroll', 'return_url' => $this->details['return_url']])->assertOk()->assertJsonPath('data.done', true);
    Queue::assertPushed(RefreshEntitlements::class, fn ($job) => $job->groupId === $this->group);
    expect($pushes())->toBe($before); // nothing pushed while the owner waits
});

it('shows a customer as Active in HQ once they pay, but leaves a paused one alone (2 Jan 2027)', function (): void {
    DirectoryGroup::query()->whereKey($this->group)->update(['status' => 'trial']);
    subscribeByCard($this->details);
    expect(DirectoryGroup::query()->findOrFail($this->group)->status)->toBe('active');
    $push = collect($this->cellCalls)->last(fn ($c) => str_ends_with($c->url(), '/status'));
    expect($push['status'])->toBe('active');

    DirectoryGroup::query()->whereKey($this->group)->update(['status' => 'paused']);
    $this->artisan('hq:sync-customer-status')->assertSuccessful();
    expect(DirectoryGroup::query()->findOrFail($this->group)->status)->toBe('paused');
});

/* R1 (ADR-0167): money safety. */

it('never charges twice when the bank’s answer gets lost: it asks the bank again and settles once', function (): void {
    subscribeByCard($this->details);
    BillingAccount::query()->find($this->group)->forceFill(['card_token' => 'test-card-timeout'])->save();
    Carbon::setTestNow(Carbon::parse('2027-03-10 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing')->expectsOutput('Charged 1, retried 0, ended 0.');

    // The recheck (run straight away by the test queue) finds the money went through.
    $renewal = HqInvoice::query()->where('kind', 'renewal')->sole();
    expect($renewal->status)->toBe('paid')->and($renewal->attempts)->toBe(0)->and($renewal->pending_ref)->toBeNull()
        ->and(Subscription::query()->sole()->status)->toBe('active');
    Notification::assertNotSentTo(new AnonymousNotifiable, BillingNotice::class, fn (BillingNotice $n) => $n->kind === 'failed');
});

it('holds retries while a lost answer is being checked, and records one failed try if the bank never confirms', function (): void {
    subscribeByCard($this->details);
    BillingAccount::query()->find($this->group)->forceFill(['card_token' => 'test-card-timeout'])->save();
    Queue::fake([RecheckCharge::class]);
    Carbon::setTestNow(Carbon::parse('2027-03-10 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing');
    $renewal = HqInvoice::query()->where('kind', 'renewal')->sole();
    expect($renewal->pending_ref)->toBe($renewal->id.'-a1')->and($renewal->attempts)->toBe(0)->and($renewal->status)->toBe('open');
    Queue::assertPushed(RecheckCharge::class, fn (RecheckCharge $j) => $j->try === 1 && $j->reference === $renewal->id.'-a1');

    // The bank never heard of it: after the last check it's one failed try, emailed once.
    Cache::forget('test-payment:'.$renewal->id.'-a1');
    $billing = app(Billing::class);
    $billing->recheck($renewal->id, $renewal->id.'-a1', 3);
    expect($renewal->refresh()->pending_ref)->not->toBeNull();
    $billing->recheck($renewal->id, $renewal->id.'-a1', count(RecheckCharge::DELAYS_MINUTES));
    $billing->recheck($renewal->id, $renewal->id.'-a1', count(RecheckCharge::DELAYS_MINUTES)); // a second check changes nothing
    expect($renewal->refresh()->attempts)->toBe(1)->and($renewal->pending_ref)->toBeNull()->and($renewal->next_attempt_on?->toDateString())->toBe('2027-03-11');
    expect(lastBillingNotice()->detail)->toContain('couldn’t confirm');
});

it('asks the owner to approve a payment their bank wants approved, with a one-tap link', function (): void {
    subscribeByCard($this->details);
    BillingAccount::query()->find($this->group)->forceFill(['card_token' => 'test-card-approve'])->save();
    Carbon::setTestNow(Carbon::parse('2027-03-10 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing');
    $mail = lastBillingNotice();
    expect($mail->kind)->toBe('approve')->and($mail->subject())->toBe('Your bank wants you to approve this month’s payment')
        ->and($mail->toMail(new AnonymousNotifiable)->actionUrl)->toBe('https://gatsheni.uwh.test/settings/plan?pay=card');
});

it('emails once before the saved card expires, with a link to put in the new one', function (): void {
    subscribeByCard($this->details);
    $account = BillingAccount::query()->find($this->group);
    expect($account->card_expires_on?->toDateString())->toBe('2030-12-31'); // from the test card
    $account->forceFill(['card_expires_on' => '2027-03-31'])->save();
    Subscription::query()->sole()->forceFill(['next_charge_on' => '2027-04-10'])->save();

    Carbon::setTestNow(Carbon::parse('2027-03-05 06:05', 'Africa/Johannesburg'));
    $this->artisan('hq:billing');
    $this->artisan('hq:billing');
    $sent = 0;
    Notification::assertSentTo(new AnonymousNotifiable, BillingNotice::class, function (BillingNotice $n) use (&$sent): bool {
        $sent += $n->kind === 'card-expiring' ? 1 : 0;

        return true;
    });
    expect($sent)->toBe(1)->and(lastBillingNotice()->toMail(new AnonymousNotifiable)->actionUrl)->toBe('https://gatsheni.uwh.test/settings/plan?pay=card');
});

it('sends Stripe a never-twice key on every charge, and records refunds and chargebacks from its webhook', function (): void {
    foreach (['billing.mode' => 'live', 'billing.provider' => 'stripe', 'stripe.secret_key' => 'sk_'.'test_'.Str::random(20), 'stripe.webhook_secret' => 'whsec_'.Str::random(24)] as $k => $v) {
        PlatformSetting::query()->create(['key' => $k, 'value' => $v]);
    }
    $whsec = PlatformSetting::query()->findOrFail('stripe.webhook_secret')->value;
    $keys = [];
    Http::fake([
        'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1']),
        'api.stripe.com/v1/payment_intents/search*' => Http::response(['data' => [['id' => 'pi_1', 'status' => 'succeeded', 'amount_received' => 114425, 'customer' => 'cus_1', 'payment_method' => 'pm_1']]]),
        'api.stripe.com/v1/payment_methods/pm_1' => Http::response(['card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2034]]),
        'api.stripe.com/v1/payment_intents' => function (Request $r) use (&$keys) {
            $keys[] = $r->header('Idempotency-Key')[0] ?? null;

            return Http::response(['id' => 'pi_2', 'status' => 'succeeded', 'amount_received' => (int) $r['amount'], 'customer' => 'cus_1', 'payment_method' => 'pm_1']);
        },
        'za-1.example/*' => Http::response(['status' => 'ok']),
    ]);
    $hook = function (array $event) use ($whsec) {
        $body = json_encode($event);
        $t = time();

        return $this->call('POST', 'http://control.uwh.test/api/v1/hq/webhooks/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', $t.'.'.$body, $whsec)], $body);
    };
    billingCall('POST', '/checkout', $this->details);
    $first = HqInvoice::query()->sole();
    $hook(['type' => 'checkout.session.completed', 'data' => ['object' => ['client_reference_id' => $first->id]]])->assertOk();
    expect($first->refresh()->status)->toBe('paid')->and(BillingAccount::query()->find($this->group)->card_expires_on?->toDateString())->toBe('2034-12-31');

    billingCall('POST', '/checkout', [...$this->details, 'package' => 'growth'])->assertJsonPath('data.done', true);
    $change = HqInvoice::query()->where('kind', 'change')->sole();
    expect($keys)->toBe(['charge-'.$change->id.'-a1']); // one key per attempt

    // Events we don't act on get 200, so Stripe doesn't keep resending them.
    $hook(['type' => 'customer.updated', 'data' => ['object' => []]])->assertOk()->assertJsonPath('status', 'ignored');
    // A part refund, the same refund again, then a chargeback.
    $hook(['type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_2', 'amount_refunded' => 5000, 'metadata' => ['reference' => $change->id.'-a1']]]])->assertOk();
    $hook(['type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_2', 'amount_refunded' => 5000, 'metadata' => ['reference' => $change->id.'-a1']]]])->assertOk();
    expect($change->refresh()->refunded_minor)->toBe(5000)->and($change->status)->toBe('paid');
    $hook(['type' => 'charge.dispute.created', 'data' => ['object' => ['payment_intent' => 'pi_2', 'amount' => $change->total_minor]]])->assertOk();
    expect($change->refresh()->disputed_at)->not->toBeNull();
    $hook(['type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_2', 'amount_refunded' => $change->total_minor, 'metadata' => []]]])->assertOk();
    expect($change->refresh()->status)->toBe('refunded')->and($change->refunded_minor)->toBe($change->total_minor);
});

it('asks Paystack what happened when it refuses a reference it has already seen, instead of failing', function (): void {
    PlatformSetting::query()->create(['key' => 'billing.mode', 'value' => 'live']);
    $secret = 'sk_'.'test_'.Str::random(20);
    PlatformSetting::query()->create(['key' => 'paystack.secret_key', 'value' => $secret]);
    $auth = ['authorization_code' => 'AUTH_x', 'reusable' => true, 'brand' => 'visa', 'last4' => '4081', 'exp_month' => '11', 'exp_year' => '2028'];
    Http::fake([
        'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc']]),
        'api.paystack.co/transaction/verify/*' => fn (Request $r) => Http::response(['data' => ['status' => 'success', 'amount' => str_contains($r->url(), '-a1') ? 48876 : 114425, 'reference' => 'r', 'authorization' => $auth]]),
        'api.paystack.co/transaction/charge_authorization' => Http::response(['status' => false, 'message' => 'Duplicate Transaction Reference'], 400),
        'za-1.example/*' => Http::response(['status' => 'ok']),
    ]);
    billingCall('POST', '/checkout', $this->details);
    billingCall('POST', '/confirm', ['reference' => HqInvoice::query()->sole()->id])->assertJsonPath('data.status', 'paid');
    expect(BillingAccount::query()->find($this->group)->card_expires_on?->toDateString())->toBe('2028-11-30');

    billingCall('POST', '/checkout', [...$this->details, 'package' => 'growth'])->assertOk();
    $change = HqInvoice::query()->where('kind', 'change')->sole();
    expect($change->status)->toBe('paid')->and($change->attempts)->toBe(0);
});

it('lets a package change that the bank never confirms simply not happen, without marking the customer behind', function (): void {
    subscribeByCard($this->details);
    BillingAccount::query()->find($this->group)->forceFill(['card_token' => 'test-card-timeout'])->save();
    Queue::fake([RecheckCharge::class]);
    billingCall('POST', '/checkout', [...$this->details, 'package' => 'growth'])->assertOk()->assertJsonPath('data.message', Billing::CONFIRMING);
    $change = HqInvoice::query()->where('kind', 'change')->sole();
    Cache::forget('test-payment:'.$change->id.'-a1');
    app(Billing::class)->recheck($change->id, $change->id.'-a1', count(RecheckCharge::DELAYS_MINUTES));
    expect($change->refresh()->status)->toBe('void')->and(Subscription::query()->sole()->status)->toBe('active')
        ->and(Subscription::query()->sole()->package_id)->toBe($this->starter->id);
});

/* R2 (ADR-0168): AI credits. */

it('sends the package’s AI credits a month (credits a person × people) with the package', function (): void {
    $this->starter->forceFill(['limits' => ['companies' => 1, 'people' => null, 'ai_credits_per_person' => 30]])->save();
    subscribeByCard($this->details); // Starter, 5 people
    $pushed = collect($this->cellCalls)->last(fn ($c) => str_ends_with($c->url(), '/entitlements'));
    expect($pushed['limits']['ai_credits'])->toBe(150);
});

it('sells AI credit packs to the saved card and adds them in the workspace once paid', function (): void {
    subscribeByCard($this->details);
    Queue::fake([PushAiCredits::class]);
    billingCall('POST', '/ai-credits', ['credits' => 123, 'return_url' => 'https://gatsheni.uwh.test/settings/plan'])->assertUnprocessable();
    billingCall('POST', '/ai-credits', ['credits' => 500, 'return_url' => 'https://evil.example/x'])->assertStatus(422);
    $r = billingCall('POST', '/ai-credits', ['credits' => 500, 'return_url' => 'https://gatsheni.uwh.test/settings/plan'])->assertOk()->json('data');
    expect($r['done'])->toBeTrue()->and($r['message'])->toContain('500 AI credits');
    $invoice = HqInvoice::query()->where('kind', 'ai-credit')->sole();
    expect($invoice->status)->toBe('paid')->and($invoice->subtotal_minor)->toBe(9900)->and($invoice->credit)->toBe(['ai' => 500]);
    Queue::assertPushed(PushAiCredits::class, fn ($j) => $j->credits === 500 && $j->reference === $invoice->id && $j->groupId === $this->group);
});
