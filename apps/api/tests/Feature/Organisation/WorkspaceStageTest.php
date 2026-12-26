<?php

declare(strict_types=1);

use App\Modules\Organisation\Contracts\WorkspaceStage;
use Tests\Support\Workspace;

/*
 * Sprint 48A (ADR-0139): the control plane moves a workspace between set-up, ready and live.
 */
it('takes the stage from the control plane only, signed, and keeps workspaces apart', function (): void {
    $ws = Workspace::create('Gatsheni Holdings');
    $other = Workspace::create('Mzansi Bank');
    $path = "/internal/v1/groups/{$ws->group->id}/stage";

    // Existing workspaces are live, so nothing they do today changes.
    expect($ws->within(fn () => app(WorkspaceStage::class)->current()))->toBe('live');

    fromControlPlane('PUT', $path, ['stage' => 'setup'], 'wrong-key')->assertUnauthorized();
    fromControlPlane('PUT', $path, ['stage' => 'nearly'])->assertStatus(422);
    fromControlPlane('PUT', $path, ['stage' => 'setup'])->assertOk()->assertJsonPath('stage', 'setup');
    fromControlPlane('PUT', '/internal/v1/groups/'.Str::uuid7().'/stage', ['stage' => 'ready'])->assertNotFound();

    expect($ws->within(fn () => [app(WorkspaceStage::class)->current(), app(WorkspaceStage::class)->allowsRealData()]))->toBe(['setup', false])
        ->and($other->within(fn () => app(WorkspaceStage::class)->current()))->toBe('live');

    fromControlPlane('PUT', $path, ['stage' => 'ready'])->assertOk();
    expect($ws->within(fn () => app(WorkspaceStage::class)->allowsRealData()))->toBeTrue();
});
