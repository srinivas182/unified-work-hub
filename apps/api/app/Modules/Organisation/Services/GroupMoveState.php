<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Organisation\Contracts\WorkspaceMove;
use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Models\Group;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use App\Support\Tenancy\TenantResolver;

/** The group's side of a move between cells (Sprint 47A-2, ADR-0134). */
final readonly class GroupMoveState implements WorkspaceMove
{
    public function __construct(private TenantContextManager $tenancy, private TenantResolver $resolver, private AuditTrail $audit) {}

    public function freeze(string $groupId): bool
    {
        return $this->setState($groupId, 'moving', 'organisation.group.moving');
    }

    public function unfreeze(string $groupId): void
    {
        $this->setState($groupId, null, 'organisation.group.move_cancelled');
    }

    public function markMoved(string $groupId): void
    {
        $this->setState($groupId, 'moved', 'organisation.group.moved_away');
    }

    public function arrived(string $groupId): void
    {
        $this->setState($groupId, null, 'organisation.group.moved_here');
    }

    private function setState(string $groupId, ?string $state, string $action): bool
    {
        return $this->tenancy->run(new TenantContext($groupId), function () use ($groupId, $state, $action): bool {
            $group = Group::query()->first();
            if ($group === null) {
                return false;
            }
            $group->forceFill(['move_state' => $state, 'move_state_at' => now()])->save();
            $this->audit->record($action, 'group', $group->id, changes: ['after' => ['move_state' => $state]], actorName: 'Unified Work Hub support');
            foreach (Domain::query()->where('group_id', $groupId)->pluck('host') as $host) {
                $this->resolver->forget((string) $host);
            }

            return true;
        });
    }
}
