<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Services\WebUrl;
use App\Support\Features\FeatureFlags;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FakePasskey;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create();
    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();
    $this->origin = rtrim(WebUrl::to($this->ws->host(), ''), '/');
});

/** Adds a passkey for whoever is signed in and returns the device. */
function addPasskey(object $test, string $name = 'My phone'): FakePasskey
{
    $options = $test->withHeader('Origin', 'http://'.$test->ws->host())
        ->postJson($test->ws->url('me/passkeys/options'), ['password' => UserFactory::PASSWORD])->assertOk()->json('data');
    $device = new FakePasskey($test->ws->host(), $test->origin);
    $test->postJson($test->ws->url('me/passkeys'), ['name' => $name, 'credential' => $device->create($options)])->assertCreated();

    return $device;
}

it('is off unless the feature is switched on for the group', function (): void {
    $this->withHeader('Origin', 'http://'.$this->ws->host())->postJson($this->ws->url('me/passkeys/options'), ['password' => UserFactory::PASSWORD])
        ->assertNotFound()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/feature-off');
    $this->getJson($this->ws->url('auth/options'))->assertOk()->assertJsonPath('data.passkeys', false)->assertJsonPath('data.providers', []);
});

it('asks for the password before adding a passkey', function (): void {
    FeatureFlags::activateForGroup(FeatureFlags::PASSKEYS, $this->ws->group->id);

    $this->withHeader('Origin', 'http://'.$this->ws->host())->postJson($this->ws->url('me/passkeys/options'), ['password' => 'wrong-password'])
        ->assertUnprocessable();
    $this->postJson($this->ws->url('me/passkeys/options'), ['password' => UserFactory::PASSWORD])
        ->assertOk()
        ->assertJsonPath('data.rp.id', $this->ws->host())
        ->assertJsonPath('data.authenticatorSelection.userVerification', 'required')
        ->assertJsonPath('data.pubKeyCredParams.0.alg', -7);
});

it('adds a passkey, lists it and signs in with it without a code', function (): void {
    FeatureFlags::activateForGroup(FeatureFlags::PASSKEYS, $this->ws->group->id);
    $device = addPasskey($this);

    $this->getJson($this->ws->url('me/passkeys'))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'My phone')->assertJsonPath('data.0.this_address', true);

    $this->postJson($this->ws->url('auth/sign-out'))->assertOk();
    app('auth')->forgetGuards();

    $start = $this->postJson($this->ws->url('auth/passkey/options'))->assertOk()->json('data');
    $this->postJson($this->ws->url('auth/passkey'), ['ticket' => $start['ticket'], 'credential' => $device->get($start['options'], $this->ws->owner->id)])
        ->assertOk()->assertJsonPath('status', 'signed_in');
    $this->getJson($this->ws->url('me'))->assertOk();
});

it('refuses a passkey answer that was not signed by the device', function (): void {
    FeatureFlags::activateForGroup(FeatureFlags::PASSKEYS, $this->ws->group->id);
    addPasskey($this);
    $this->postJson($this->ws->url('auth/sign-out'))->assertOk();
    app('auth')->forgetGuards();

    $impostor = new FakePasskey($this->ws->host(), $this->origin);
    $start = $this->postJson($this->ws->url('auth/passkey/options'))->assertOk()->json('data');
    $answer = $impostor->get($start['options'], $this->ws->owner->id);
    $answer['id'] = $answer['rawId'] = FakePasskey::b64(random_bytes(16));

    $this->postJson($this->ws->url('auth/passkey'), ['ticket' => $start['ticket'], 'credential' => $answer])
        ->assertUnprocessable()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/sign-in-failed');
});

it('uses each sign-in ticket once', function (): void {
    FeatureFlags::activateForGroup(FeatureFlags::PASSKEYS, $this->ws->group->id);
    $device = addPasskey($this);
    $this->postJson($this->ws->url('auth/sign-out'))->assertOk();
    app('auth')->forgetGuards();

    $start = $this->postJson($this->ws->url('auth/passkey/options'))->assertOk()->json('data');
    $answer = $device->get($start['options'], $this->ws->owner->id);
    $this->postJson($this->ws->url('auth/passkey'), ['ticket' => $start['ticket'], 'credential' => $answer])->assertOk();
    $this->postJson($this->ws->url('auth/passkey'), ['ticket' => $start['ticket'], 'credential' => $answer])->assertUnprocessable();
});

it('won’t sign someone into a workspace they don’t belong to', function (): void {
    FeatureFlags::activateForGroup(FeatureFlags::PASSKEYS, $this->ws->group->id);
    $device = addPasskey($this);
    $other = Workspace::create();
    FeatureFlags::activateForGroup(FeatureFlags::PASSKEYS, $other->group->id);
    app('auth')->forgetGuards();

    // The passkey belongs to the first workspace's address, so the other address can't use it.
    $start = $this->postJson($other->url('auth/passkey/options'))->assertOk()->json('data');
    $this->postJson($other->url('auth/passkey'), ['ticket' => $start['ticket'], 'credential' => $device->get($start['options'], $this->ws->owner->id)])
        ->assertUnprocessable();
});

it('removes a passkey; nobody else can remove it', function (): void {
    FeatureFlags::activateForGroup(FeatureFlags::PASSKEYS, $this->ws->group->id);
    addPasskey($this);
    $id = $this->getJson($this->ws->url('me/passkeys'))->json('data.0.id');

    $member = $this->ws->addMember('member');
    actAs($this->ws, $member);
    $this->deleteJson($this->ws->url("me/passkeys/{$id}"))->assertNotFound();

    actAs($this->ws, $this->ws->owner);
    $this->deleteJson($this->ws->url("me/passkeys/{$id}"))->assertNoContent();
    $this->getJson($this->ws->url('me/passkeys'))->assertJsonCount(0, 'data');
});
