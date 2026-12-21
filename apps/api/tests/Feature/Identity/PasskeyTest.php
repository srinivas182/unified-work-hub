<?php

declare(strict_types=1);

use App\Support\Features\FeatureFlags;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create();
    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();
});

it('is off unless the feature is switched on for the group', function (): void {
    $this->withHeader('Origin', 'http://'.$this->ws->host())->postJson($this->ws->url('me/passkeys/options'))
        ->assertNotFound()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/feature-off');
});

it('creates registration options bound to the workspace address when on', function (): void {
    FeatureFlags::activateForGroup(FeatureFlags::PASSKEYS, $this->ws->group->id);

    $this->withHeader('Origin', 'http://'.$this->ws->host())->postJson($this->ws->url('me/passkeys/options'))
        ->assertOk()
        ->assertJsonPath('data.rp.id', $this->ws->host())
        ->assertJsonPath('data.authenticatorSelection.userVerification', 'required')
        ->assertJsonPath('data.pubKeyCredParams.0.alg', -7);
});
