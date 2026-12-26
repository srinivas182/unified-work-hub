<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Models\Cell;
use App\Modules\Hq\Models\HqSecurityAlert;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Notifications\SecurityAlertMail;
use App\Support\Security\PublicHost;
use App\Support\Security\RequestSignature;
use App\Support\Security\SecurityAlerts;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 54D (ADR-0154): security alerts reach HQ, and outgoing calls are
 * pinned to the address that was checked.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->cellSecret = Str::random(64);
    Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => $this->cellSecret]);
});

afterEach(fn () => PublicHost::resolveWith(null));

function alertFromCell(string $id, array $body, string $secret): TestResponse
{
    $path = "/internal/v1/security-alerts/{$id}";
    $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $headers = RequestSignature::headers('za-1', $secret, 'PUT', $path, $json);

    return test()->call('PUT', 'http://control.uwh.test'.$path, [], [], [],
        collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all()
            + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $json);
}

function alertStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role), 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();

    return $staff;
}

function alertHq(HqStaff $staff, string $method, string $path): TestResponse
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, 0)])->assertOk();

    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path);
}

it('takes signed alerts from a cell, once each, and emails security people for high and critical ones', function (): void {
    $owner = alertStaff('owner');
    $support = alertStaff('support');
    $body = ['kind' => 'malware.upload', 'severity' => 'high', 'summary' => 'Someone tried to upload a file with malware', 'context' => ['threat' => 'Eicar'], 'group_id' => null];
    $id = (string) Str::uuid7();

    alertFromCell($id, $body, 'wrong-secret')->assertUnauthorized();
    alertFromCell($id, $body, $this->cellSecret)->assertCreated();
    alertFromCell($id, $body, $this->cellSecret)->assertCreated(); // a retry
    expect(HqSecurityAlert::query()->count())->toBe(1)->and(HqSecurityAlert::query()->first()?->cell)->toBe('za-1');
    Notification::assertSentTo($owner, SecurityAlertMail::class, fn (SecurityAlertMail $m): bool => $m->kind === 'malware.upload');
    Notification::assertNotSentTo($support, SecurityAlertMail::class);

    alertFromCell((string) Str::uuid7(), [...$body, 'kind' => 'sending.limit', 'severity' => 'medium'], $this->cellSecret)->assertCreated();
    Notification::assertSentToTimes($owner, SecurityAlertMail::class, 1); // medium: listed, not emailed
});

it('lists alerts for security people only, and records who looked at one', function (): void {
    $owner = alertStaff('owner');
    $support = alertStaff('support');
    SecurityAlerts::raise('hq.sign_in.locked', 'critical', 'HQ sign-in locked after repeated failures', ['email_hash' => 'abc']);
    $id = HqSecurityAlert::query()->value('id');

    alertHq($support, 'GET', 'security-alerts')->assertForbidden();
    $list = alertHq($owner, 'GET', 'security-alerts')->assertOk()->json('data');
    expect($list[0])->toMatchArray(['kind' => 'hq.sign_in.locked', 'severity' => 'critical', 'acknowledged' => null]);
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson("http://hq.uwh.test/api/v1/hq/security-alerts/{$id}/acknowledge")->assertOk();
    expect(test()->withHeader('Origin', 'http://hq.uwh.test')->getJson('http://hq.uwh.test/api/v1/hq/security-alerts')->json('data.0.acknowledged.by'))->toBe('Owner');
});

it('sends the same kind of alert for the same workspace at most once an hour', function (): void {
    $group = (string) Str::uuid7();
    SecurityAlerts::raise('ai.limit', 'medium', 'The daily AI request limit was reached', [], $group);
    SecurityAlerts::raise('ai.limit', 'medium', 'The daily AI request limit was reached', [], $group);
    SecurityAlerts::raise('ai.limit', 'medium', 'The daily AI request limit was reached', [], (string) Str::uuid7());
    expect(HqSecurityAlert::query()->count())->toBe(2);
    $this->travel(61)->minutes();
    SecurityAlerts::raise('ai.limit', 'medium', 'The daily AI request limit was reached', [], $group);
    expect(HqSecurityAlert::query()->count())->toBe(3);
});

it('pins outgoing calls to the address that was checked, and refuses private ones', function (): void {
    PublicHost::resolveWith(fn (string $host): array => match ($host) {
        'hooks.partner.example' => ['196.25.1.10'],
        'v6.partner.example' => ['2c0f:fb50:4002::1'],
        default => ['10.0.0.5'],
    });
    expect(PublicHost::pinned('https://hooks.partner.example/uwh', [443]))->toBe(['curl' => [CURLOPT_RESOLVE => ['hooks.partner.example:443:196.25.1.10']]])
        ->and(PublicHost::pinned('https://v6.partner.example:8443/x', [443, 8443]))->toBe(['curl' => [CURLOPT_RESOLVE => ['v6.partner.example:8443:[2c0f:fb50:4002::1]']]])
        ->and(PublicHost::pinned('https://intranet.partner.example/x', [443]))->toBeNull()
        ->and(PublicHost::pinned('https://hooks.partner.example:22/x', [443]))->toBeNull()
        ->and(PublicHost::pinned('file:///etc/passwd', [443]))->toBeNull();
});
