<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 29A (ADR-0074): the package HQ sends applies at once: modules outside
 * it are locked (data kept), the owner can try one free, and limits on
 * companies and people are checked in one place.
 */
beforeEach(function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-04-01 09:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekasi iT Solutions');
});

afterEach(fn () => Carbon::setTestNow());

function sendPackage(array $modules, array $limits = ['companies' => null, 'people' => null], int $trialDays = 14): void
{
    fromControlPlane('PUT', '/internal/v1/groups/'.test()->ws->group->id.'/entitlements', ['package' => ['key' => 'starter', 'name' => 'Starter'], 'modules' => $modules,
        'limits' => $limits, 'status' => 'active', 'trial_ends_on' => null, 'trial_days' => $trialDays,
        'offers' => [['key' => 'starter', 'name' => 'Starter', 'modules' => $modules], ['key' => 'growth', 'name' => 'Growth', 'modules' => [...$modules, 'site', 'property', 'delivery']]]])->assertOk();
}

it('locks modules outside the package at once, keeps their data, and lets the owner try one free', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('PUT', "companies/{$this->co}/modules/site", ['on' => true])->assertOk();
    $job = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Kitchen'])->json('data.id');
    api('POST', "jobs/{$job}/site-logs", ['work_done' => 'Slab poured', 'log_date' => '2027-04-01'])->assertCreated();

    sendPackage(['work', 'desk', 'leave']);
    $me = api('GET', 'me')->assertOk()->json('data');
    expect($me['modules_locked']['site'])->toBe(['package' => 'Growth', 'trial_days' => 14, 'can_try' => true])
        ->and($me['modules_off'][$this->co])->toContain('site')->and($me['modules_locked'])->not->toHaveKey('leave');
    api('GET', "jobs/{$job}/site-logs")->assertForbidden();
    api('PUT', "companies/{$this->co}/modules/site", ['on' => true])->assertForbidden()->assertJsonPath('detail', 'It’s in Growth. Try it free for 14 days.');
    $this->ws->within(fn () => expect(DB::table('site_logs')->count())->toBe(1)); // nothing deleted

    $tried = api('POST', "companies/{$this->co}/modules/site/trial")->assertOk()->json('data');
    expect($tried['until'])->toBe('2027-04-15')->and($tried['module']['on'])->toBeTrue();
    expect(api('GET', "jobs/{$job}/site-logs")->assertOk()->json('data.logs'))->toHaveCount(1);
    api('POST', "companies/{$this->co}/modules/property/trial")->assertOk();
    api('POST', "companies/{$this->co}/modules/property/trial")->assertStatus(409)->assertJsonPath('title', 'Already yours');

    // After the trial: locked again, can't be tried twice, data still there.
    Carbon::setTestNow(Carbon::parse('2027-04-16 09:00', 'Africa/Johannesburg'));
    api('GET', "jobs/{$job}/site-logs")->assertForbidden();
    expect(api('GET', 'me')->json('data.modules_locked.site.can_try'))->toBeFalse();
    api('POST', "companies/{$this->co}/modules/site/trial")->assertStatus(409);

    // Upgraded in HQ: open again straight away, with the old log.
    sendPackage(['work', 'desk', 'leave', 'site']);
    expect(api('GET', "jobs/{$job}/site-logs")->assertOk()->json('data.logs'))->toHaveCount(1);
    expect((array) api('GET', 'me')->json('data.modules_locked'))->not->toHaveKey('site');
});

it('checks the package’s limits on companies and people in one place', function (): void {
    actAs($this->ws, $this->ws->owner);
    sendPackage(['work'], ['companies' => 2, 'people' => 2]);
    api('POST', 'companies', ['name' => 'Gatsheni Logistics'])->assertForbidden()
        ->assertJsonPath('detail', 'The Starter package includes 2 companies. Move to a bigger package to add more; nothing you have now changes.');
    // The owner is 1 person: one more invitation fits, the next doesn't.
    api('POST', 'invitations', ['company_id' => $this->co, 'email' => 'thabo@example.invalid', 'role' => 'staff'])->assertCreated();
    api('POST', 'invitations', ['company_id' => $this->co, 'email' => 'zodwa@example.invalid', 'role' => 'staff'])->assertForbidden()
        ->assertJsonPath('title', 'Your package is full');
    sendPackage(['work'], ['companies' => null, 'people' => null]);
    api('POST', 'invitations', ['company_id' => $this->co, 'email' => 'zodwa@example.invalid', 'role' => 'staff'])->assertCreated();
});

it('allows everything when no package has been set, and only takes packages from the control plane', function (): void {
    actAs($this->ws, $this->ws->owner);
    expect((array) api('GET', 'me')->json('data.modules_locked'))->toBe([]);
    api('PUT', "companies/{$this->co}/modules/site", ['on' => true])->assertOk();
    fromControlPlane('PUT', '/internal/v1/groups/'.$this->ws->group->id.'/entitlements', ['package' => ['key' => 'x', 'name' => 'X'], 'modules' => [], 'limits' => [], 'status' => 'active',
        'trial_ends_on' => null, 'trial_days' => 14, 'offers' => []], 'not-the-key')->assertUnauthorized();
    $other = Workspace::create('Other Group', ['Other Co']);
    sendPackage(['work']);
    $other->within(fn () => expect(DB::table('organisation_entitlements')->count())->toBe(0));
});
