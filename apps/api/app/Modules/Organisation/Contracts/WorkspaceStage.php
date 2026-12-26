<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Contracts;

/**
 * Where a workspace is on the way to real use (Sprint 48A, ADR-0139):
 * "setup" (sample information only), "ready" (real information may be imported) or "live".
 * HQ moves a workspace forward only when its cell's hosting safeguards are confirmed.
 */
interface WorkspaceStage
{
    public const SETUP = 'setup';

    public const READY = 'ready';

    public const LIVE = 'live';

    public const ALL = [self::SETUP, self::READY, self::LIVE];

    /** The current workspace's stage. */
    public function current(): string;

    /** Whether real personal information may be imported into the current workspace. */
    public function allowsRealData(): bool;

    /** Sets a hosted workspace's stage; false when the workspace isn't in this cell. */
    public function set(string $groupId, string $stage): bool;
}
