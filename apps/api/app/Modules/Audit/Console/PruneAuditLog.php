<?php

declare(strict_types=1);

namespace App\Modules\Audit\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Removes audit events older than each group's retention (never under 90 days). */
final class PruneAuditLog extends Command
{
    protected $signature = 'audit:prune';

    protected $description = 'Remove audit log events past their retention period';

    public function handle(): int
    {
        $row = DB::selectOne('select audit_prune(?) as removed', [(int) config('uwh.audit.retention_days', 365)]);
        $removed = is_object($row) && isset($row->removed) ? (int) $row->removed : 0;
        $this->info("Removed {$removed} audit events.");

        return self::SUCCESS;
    }
}
