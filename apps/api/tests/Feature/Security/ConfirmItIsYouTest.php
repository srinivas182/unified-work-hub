<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Services\WebUrl;
use App\Support\Features\FeatureFlags;
use App\Support\Security\Alerts\SecurityAlertRaised;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\FakePasskey;
use Tests\Support\Workspace;

/*
 * Sprint 54A-2 (ADR-0151): "confirm it's you" before risky actions. A stolen
 * session cookie, a phone token or an unlocked laptop isn't enough to change
 * roles, create keys, change where salaries are paid or export data.
 */
beforeEach(function (): void {
    config(['uwh.identity.recent_auth' => true]);
    Notification::fake();
    Mail::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
});

function newRole(): TestResponse
{
    return api('POST', 'roles', ['name' => 'Site manager', 'base' => 'staff', 'company_id' => test()->ekasi, 'permissions' => ['organisation.company.view']]);
}

it('asks before a role change, accepts the password, then lets it through for ten minutes', function (): void {
    newRole()->assertForbidden()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/confirm-it-is-you')->assertJsonPath('minutes', 10);

    api('GET', 'me/confirm')->assertOk()->assertJsonPath('data.confirmed', false)
        ->assertJsonPath('data.methods', ['password' => true, 'code' => false, 'passkey' => false]);
    api('POST', 'me/confirm', ['password' => 'not my password at all'])->assertUnprocessable()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/confirm-failed');
    api('POST', 'me/confirm', ['password' => UserFactory::PASSWORD])->assertOk()->assertJsonPath('status', 'confirmed');

    newRole()->assertCreated();
    api('GET', 'me/confirm')->assertOk()->assertJsonPath('data.confirmed', true);

    $this->travel(11)->minutes();
    api('POST', 'roles', ['name' => 'Another', 'base' => 'staff', 'company_id' => $this->ekasi, 'permissions' => ['organisation.company.view']])
        ->assertForbidden()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/confirm-it-is-you');
});

it('keeps a confirmation to one device: another session or phone must confirm for itself', function (): void {
    api('POST', 'me/confirm', ['password' => UserFactory::PASSWORD])->assertOk();
    newRole()->assertCreated();

    actAs($this->ws, $this->ws->owner); // a new browser session
    api('POST', 'roles', ['name' => 'Second', 'base' => 'staff', 'company_id' => $this->ekasi, 'permissions' => ['organisation.company.view']])->assertForbidden();

    $this->flushSession();
    app('auth')->forgetGuards();
    $token = (string) $this->postJson($this->ws->url('auth/mobile/sign-in'), ['identifier' => $this->ws->owner->email, 'password' => UserFactory::PASSWORD,
        'device_name' => 'Phone', 'device_id' => (string) Str::uuid()])->assertOk()->json('tokens.access_token');
    $this->withToken($token)->postJson($this->ws->url('roles'), ['name' => 'Third', 'base' => 'staff', 'company_id' => $this->ekasi, 'permissions' => ['organisation.company.view']])
        ->assertForbidden();
    app('auth')->forgetGuards();
    $this->withToken($token)->postJson($this->ws->url('me/confirm'), ['password' => UserFactory::PASSWORD])->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($token)->postJson($this->ws->url('roles'), ['name' => 'Third', 'base' => 'staff', 'company_id' => $this->ekasi, 'permissions' => ['organisation.company.view']])
        ->assertCreated();
});

it('accepts a two-step code instead of the password', function (): void {
    $secret = (new Google2FA)->generateSecretKey(32);
    $this->ws->owner->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
    app('auth')->forgetGuards();

    api('GET', 'me/confirm')->assertOk()->assertJsonPath('data.methods.code', true);
    api('POST', 'me/confirm', ['code' => '000000'])->assertUnprocessable();
    api('POST', 'me/confirm', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertOk();
    newRole()->assertCreated();
});

it('accepts this person’s passkey, but not someone else’s', function (): void {
    FeatureFlags::activateForGroup(FeatureFlags::PASSKEYS, $this->ws->group->id);
    $origin = rtrim(WebUrl::to($this->ws->host(), ''), '/');
    $options = api('POST', 'me/passkeys/options', ['password' => UserFactory::PASSWORD])->assertOk()->json('data');
    $device = new FakePasskey($this->ws->host(), $origin);
    api('POST', 'me/passkeys', ['name' => 'Laptop', 'credential' => $device->create($options)])->assertCreated();

    // Thabo's passkey can't confirm for the owner.
    $thabo = $this->ws->addMember('group_admin', 'Gatsheni Holdings');
    actAs($this->ws, $thabo);
    $options = api('POST', 'me/passkeys/options', ['password' => UserFactory::PASSWORD])->assertOk()->json('data');
    $thabosDevice = new FakePasskey($this->ws->host(), $origin);
    api('POST', 'me/passkeys', ['name' => 'Thabo phone', 'credential' => $thabosDevice->create($options)])->assertCreated();

    actAs($this->ws, $this->ws->owner);
    api('GET', 'me/confirm')->assertOk()->assertJsonPath('data.methods.passkey', true);
    $start = api('POST', 'me/confirm/passkey')->assertOk()->json('data');
    api('POST', 'me/confirm', ['ticket' => $start['ticket'], 'credential' => $thabosDevice->get($start['options'], $thabo->id)])->assertUnprocessable();

    $start = api('POST', 'me/confirm/passkey')->assertOk()->json('data');
    api('POST', 'me/confirm', ['ticket' => $start['ticket'], 'credential' => $device->get($start['options'], $this->ws->owner->id)])->assertOk();
    newRole()->assertCreated();
});

it('stops guessing after five wrong tries', function (): void {
    Event::fake([SecurityAlertRaised::class]);
    for ($i = 0; $i < 5; $i++) {
        api('POST', 'me/confirm', ['password' => 'wrong-'.$i])->assertUnprocessable();
    }
    api('POST', 'me/confirm', ['password' => UserFactory::PASSWORD])->assertStatus(429);
    Event::assertDispatched(SecurityAlertRaised::class, fn ($e): bool => $e->alert['kind'] === 'confirm.locked'); // Sprint 54D
});

it('asks before a payroll bank change, but not for other pay changes', function (): void {
    $staff = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Lerato Mokoena', 'job_title' => 'Field technician', 'start_date' => '2026-02-01'])
        ->assertCreated()->json('data.record.id');
    $pay = ['company_id' => $this->ekasi, 'staff_record_id' => $staff, 'basis' => 'salary', 'frequency' => 'monthly', 'salary_minor' => 2500000,
        'hours_per_week' => 40, 'medical_members' => 0, 'date_of_birth' => '1988-04-12'];

    api('POST', 'payroll/employees', [...$pay, 'bank' => 'fnb', 'bank_account' => '62000004417'])->assertForbidden()
        ->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/confirm-it-is-you');
    $id = api('POST', 'payroll/employees', $pay)->assertCreated()->json('data.id');

    api('POST', 'me/confirm', ['password' => UserFactory::PASSWORD])->assertOk();
    api('PUT', "payroll/employees/{$id}", [...$pay, 'bank' => 'fnb', 'bank_account' => '62000004417'])->assertOk();

    $this->travel(11)->minutes();
    api('PUT', "payroll/employees/{$id}", [...$pay, 'salary_minor' => 2600000, 'bank' => 'fnb'])->assertOk(); // same bank, no new number
    api('PUT', "payroll/employees/{$id}", [...$pay, 'bank' => 'capitec', 'bank_account' => '1234567890'])->assertForbidden();
});

it('guards the other risky actions', function (string $method, string $path): void {
    api($method, $path, ['company_id' => $this->ekasi])->assertForbidden()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/confirm-it-is-you');
})->with([
    'data export' => ['POST', 'me/privacy/export'],
    'asking to delete my data' => ['POST', 'me/privacy/delete'],
    'group security rules' => ['PUT', 'group/security'],
    'single sign-on' => ['PUT', 'group/sso'],
    'cancelling the subscription' => ['POST', 'subscription/cancel'],
    'API keys' => ['POST', 'developers/keys'],
    'webhooks' => ['POST', 'developers/webhooks'],
]);
