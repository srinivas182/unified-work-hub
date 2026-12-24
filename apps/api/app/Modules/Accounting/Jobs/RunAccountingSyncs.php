<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Jobs;

use App\Modules\Accounting\Models\SyncConnection;
use App\Modules\Accounting\Services\Sync\AccountingSync;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/** Runs one workspace's due accounting syncs (Sprint 36A). */
final class RunAccountingSyncs implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, AccountingSync $sync, Organisations $organisations): void
    {
        $due = DB::table('acc_sync_runs')->where('group_id', $this->groupId)->where('next_run_at', '<=', now())->pluck('connection_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($due, $sync): void {
            foreach (SyncConnection::query()->whereIn('id', $due)->get() as $connection) {
                if ($connection->status !== 'connected') {
                    DB::table('acc_sync_runs')->where('connection_id', $connection->id)->delete();

                    continue;
                }
                try {
                    $sync->run($connection);
                } catch (ProblemException) {
                    // Kept on the connection as last_error; the next run is already scheduled.
                }
            }
        });
    }
}
