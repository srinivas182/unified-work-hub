<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Models\Settings;
use App\Modules\Billing\Services\Statements;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/** Sends one workspace's monthly statements that are due (Sprint 34C). */
final class SendMonthlyStatements implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, Statements $statements, Organisations $organisations): void
    {
        $today = CarbonImmutable::today();
        $due = DB::table('billing_statement_due')->where('group_id', $this->groupId)->where('next_run_on', '<=', $today->toDateString())->pluck('company_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($due, $statements, $today): void {
            foreach ($due as $companyId) {
                $day = Settings::query()->where('company_id', $companyId)->value('statement_day');
                if ($day === null) {
                    DB::table('billing_statement_due')->where('company_id', $companyId)->delete();

                    continue;
                }
                // Statements up to the end of last month.
                $statements->sendAll($companyId, $today->subMonthNoOverflow()->endOfMonth()->toDateString());
                DB::table('billing_statement_due')->where('company_id', $companyId)->update(['next_run_on' => Statements::nextRun((int) $day, $today)]);
            }
        });
    }
}
