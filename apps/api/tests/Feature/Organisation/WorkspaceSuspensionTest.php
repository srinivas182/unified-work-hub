<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditEvent;
use App\Support\Features\FeatureFlags;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
});

it('lets HQ pause a workspace, leaving only its branding visible', function (): void {
    fromControlPlane('PUT', "/internal/v1/groups/{$this->ws->group->id}/status", ['status' => 'suspended', 'reason' => 'Unpaid'])
        ->assertOk();

    signInWeb($this->ws, (string) $this->ws->owner->email)->assertStatus(423)
        ->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/workspace-suspended');
    $this->getJson($this->ws->companyUrl('Ekasi iT Solutions', 'workspace'))->assertOk()->assertJsonPath('data.suspended', true);

    $event = $this->ws->within(fn () => AuditEvent::query()->where('action', 'organisation.group.suspended')->firstOrFail());
    expect($event->changes['reason'])->toBe('Unpaid')->and($event->actor_name)->toBe('Unified Work Hub support');

    fromControlPlane('PUT', "/internal/v1/groups/{$this->ws->group->id}/status", ['status' => 'active'])->assertOk();
    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();
    $this->getJson($this->ws->url('workspace'))->assertJsonPath('data.suspended', false);
});

it('accepts only signed calls from the control plane, for groups in this cell', function (): void {
    fromControlPlane('PUT', "/internal/v1/groups/{$this->ws->group->id}/status", ['status' => 'suspended'], 'wrong-key')->assertUnauthorized();
    fromControlPlane('PUT', '/internal/v1/groups/'.Str::uuid7().'/status', ['status' => 'suspended'])->assertNotFound();
    fromControlPlane('PUT', "/internal/v1/groups/{$this->ws->group->id}/status", ['status' => 'deleted'])->assertUnprocessable();
});

it('lets HQ switch features on, off or back to the default for one workspace', function (): void {
    $other = Workspace::create('Other Group');
    fromControlPlane('PUT', "/internal/v1/groups/{$this->ws->group->id}/features", ['features' => ['passkeys' => true, 'unknown-future-flag' => true]])
        ->assertOk()->assertJsonPath('data.passkeys', true);

    expect(FeatureFlags::activeForGroup(FeatureFlags::PASSKEYS, $this->ws->group->id))->toBeTrue()
        ->and(FeatureFlags::activeForGroup(FeatureFlags::PASSKEYS, $other->group->id))->toBeFalse();

    fromControlPlane('PUT', "/internal/v1/groups/{$this->ws->group->id}/features", ['features' => ['passkeys' => null]])
        ->assertOk()->assertJsonPath('data.passkeys', false);
});
