<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\WorkspacePause;
use App\Modules\Organisation\Contracts\WorkspaceState;
use App\Modules\Organisation\Events\WorkspaceReleased;
use App\Modules\Organisation\Jobs\SyncGroupToDirectory;
use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Models\Group;
use App\Modules\Organisation\Notifications\WorkspaceQuarantineNotice;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Support\Facades\DB;

/**
 * HQ pauses and restores workspaces (ADR-0021). The cell owns the group
 * record, so HQ asks the cell, which then reports back through the directory.
 */
final readonly class GroupStatusService implements WorkspacePause, WorkspaceState
{
    public function __construct(
        private TenantContextManager $tenancy,
        private TenantResolver $resolver,
        private AuditTrail $audit,
        private People $people,
    ) {}

    public function quarantined(string $groupId): bool
    {
        return $this->tenancy->run(new TenantContext($groupId), static fn (): bool => Group::query()->value('status') === Group::STATUS_QUARANTINED);
    }

    public function pause(string $groupId, string $reason): bool
    {
        return $this->set($groupId, Group::STATUS_SUSPENDED, $reason);
    }

    /** @return bool false when the group isn't hosted in this cell */
    public function set(string $groupId, string $status, ?string $reason, ?string $message = null): bool
    {
        return $this->tenancy->run(new TenantContext($groupId), function () use ($groupId, $status, $reason, $message): bool {
            $group = Group::query()->first();
            if ($group === null) {
                return false;
            }
            if ($group->status === $status) {
                return true;
            }

            // Leaving "suspended" goes back to active; trials restart as active too.
            $before = $group->status;
            DB::transaction(function () use ($group, $status, $reason, $before): void {
                $group->forceFill(['status' => $status])->save();
                $this->audit->record(
                    match ($status) {
                        Group::STATUS_SUSPENDED => 'organisation.group.suspended',
                        Group::STATUS_QUARANTINED => 'organisation.group.quarantined',
                        default => $before === Group::STATUS_QUARANTINED ? 'organisation.group.released' : 'organisation.group.resumed',
                    },
                    'group', $group->id, changes: ['before' => ['status' => $before], 'after' => ['status' => $status], 'reason' => $reason],
                    actorName: 'Unified Work Hub support',
                );
                SyncGroupToDirectory::dispatch($group->id)->afterCommit();
            });

            foreach (Domain::query()->where('group_id', $groupId)->pluck('host') as $host) {
                $this->resolver->forget((string) $host);
            }

            // Sprint 31C: the owners hear about a quarantine, and when it's lifted; held messages then go out.
            if ($status === Group::STATUS_QUARANTINED || $before === Group::STATUS_QUARANTINED) {
                $owners = $this->people->withRole('group_owner', null);
                $host = Domain::query()->where('group_id', $groupId)->where('is_primary', true)->value('host');
                $this->people->notify($owners, new WorkspaceQuarantineNotice($status === Group::STATUS_QUARANTINED, $message, 'https://'.(string) $host));
            }
            if ($before === Group::STATUS_QUARANTINED && $status !== Group::STATUS_QUARANTINED) {
                WorkspaceReleased::dispatch($groupId);
            }

            return true;
        });
    }
}
