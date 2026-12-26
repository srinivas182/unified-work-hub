<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Organisation\Contracts\WorkspaceStage;
use App\Modules\Organisation\Models\Group;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/** The workspace's stage on the way to real use (Sprint 48A, ADR-0139). */
final readonly class GroupStage implements WorkspaceStage
{
    public function __construct(private TenantContextManager $tenancy, private AuditTrail $audit) {}

    public function current(): string
    {
        $stage = Group::query()->value('stage');

        return is_string($stage) && in_array($stage, self::ALL, true) ? $stage : self::LIVE;
    }

    public function allowsRealData(): bool
    {
        return $this->current() !== self::SETUP;
    }

    public function set(string $groupId, string $stage): bool
    {
        if (! in_array($stage, self::ALL, true)) {
            throw new \InvalidArgumentException("Unknown stage {$stage}.");
        }

        return $this->tenancy->run(new TenantContext($groupId), function () use ($stage): bool {
            $group = Group::query()->first();
            if ($group === null) {
                return false;
            }
            $before = (string) ($group->getAttribute('stage') ?? self::LIVE);
            if ($before !== $stage) {
                $group->forceFill(['stage' => $stage, 'stage_at' => now()])->save();
                $this->audit->record('organisation.group.stage_changed', 'group', $group->id, changes: ['before' => ['stage' => $before], 'after' => ['stage' => $stage]], actorName: 'Unified Work Hub support');
            }

            return true;
        });
    }
}
