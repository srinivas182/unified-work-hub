<?php

declare(strict_types=1);

use App\Modules\Audit\Contracts\AuditTrail;
use App\Support\Security\Alerts\SecurityAlertRaised;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/* Sprint 54D (finding 14): risky actions in a workspace reach HQ as alerts to review. */
it('tells HQ about new keys, new admins and bulk exports, but not everyday changes', function (): void {
    Event::fake([SecurityAlertRaised::class]);
    $ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    app(TenantContextManager::class)->set(new TenantContext($ws->group->id));
    $audit = app(AuditTrail::class);
    $id = (string) Str::uuid7();

    $audit->record('clients.client.created', 'client', $id);
    $audit->record('identity.person.role_changed', 'person', $id, null, ['before' => ['role' => 'staff'], 'after' => ['role' => 'manager']]);
    Event::assertNotDispatched(SecurityAlertRaised::class);

    $audit->record('developers.key.created', 'api_key', $id);
    $audit->record('identity.person.role_changed', 'person', $id, null, ['before' => ['role' => 'staff'], 'after' => ['role' => 'admin']]);
    $audit->record('identity.privacy.export_requested', 'person', $id);
    $kinds = Event::dispatched(SecurityAlertRaised::class)->map(fn (array $e): string => $e[0]->alert['kind'].':'.$e[0]->alert['group_id'])->all();
    expect($kinds)->toBe([
        'risky.developers.key.created:'.$ws->group->id,
        'risky.identity.person.role_changed:'.$ws->group->id,
        'risky.identity.privacy.export_requested:'.$ws->group->id,
    ]);
});
