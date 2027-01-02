<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Models\RecurringDue;
use App\Modules\Billing\Models\RecurringInvoice;
use App\Modules\Billing\Services\RecurringRunner;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Dates\SaDate;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Makes one workspace's repeating invoices that are due today (Batch C,
 * ADR-0171), each as the person who set it up.
 */
final class MakeRepeatInvoices implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, Organisations $organisations, AuthFactory $auth, RecurringRunner $runner): void
    {
        $today = SaDate::todayImmutable();
        $due = RecurringDue::query()->where('group_id', $this->groupId)->whereDate('next_on', '<=', $today->toDateString())->pluck('recurring_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        /** @var array<string, string> $owners */
        $owners = $tenancy->run(new TenantContext($this->groupId, $companies), fn (): array => RecurringInvoice::query()->whereIn('id', $due)->pluck('created_by', 'id')->all());
        foreach ($owners as $repeatId => $userId) {
            $tenancy->run(new TenantContext($this->groupId, $companies, $userId), function () use ($auth, $runner, $repeatId, $userId, $today): void {
                $auth->forgetGuards();
                $auth->shouldUse('web');
                $auth->guard('web')->onceUsingId($userId);
                try {
                    $runner->run($repeatId, $today);
                } finally {
                    $auth->forgetGuards();
                }
            });
        }
    }
}
