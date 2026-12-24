<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Organisation\Contracts\WorkspacePause;
use App\Modules\Organisation\Jobs\SyncGroupToDirectory;
use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Models\Group;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Support\Facades\DB;

/**
 * HQ pauses and restores workspaces (ADR-0021). The cell owns the group
 * record, so HQ asks the cell, which then reports back through the directory.
 */
final readonly class GroupStatusService implements WorkspacePause
{
    public function __construct(
        private TenantContextManager $tenancy,
        private TenantResolver $resolver,
        private AuditTrail $audit,
    ) {}

    public function pause(string $groupId, string $reason): bool
    {
        return $this->set($groupId, Group::STATUS_SUSPENDED, $reason);
    }

    /** @return bool false when the group isn't hosted in this cell */
    public function set(string $groupId, string $status, ?string $reason): bool
    {
        return $this->tenancy->run(new TenantContext($groupId), function () use ($groupId, $status, $reason): bool {
            $group = Group::query()->first();
            if ($group === null) {
                return false;
            }
            if ($group->status === $status) {
                return true;
            }

            // Leaving "suspended" goes back to active; trials restart as active too.
            DB::transaction(function () use ($group, $status, $reason): void {
                $before = $group->status;
                $group->forceFill(['status' => $status])->save();
                $this->audit->record(
                    $status === Group::STATUS_SUSPENDED ? 'organisation.group.suspended' : 'organisation.group.resumed',
                    'group', $group->id, changes: ['before' => ['status' => $before], 'after' => ['status' => $status], 'reason' => $reason],
                    actorName: 'Unified Work Hub support',
                );
                SyncGroupToDirectory::dispatch($group->id)->afterCommit();
            });

            foreach (Domain::query()->where('group_id', $groupId)->pluck('host') as $host) {
                $this->resolver->forget((string) $host);
            }

            return true;
        });
    }
}
