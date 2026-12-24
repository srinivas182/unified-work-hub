<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Jobs;

use App\Modules\Accounting\Models\BankFeed;
use App\Modules\Accounting\Services\Banking\BankFeeds;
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

/** Fetches one workspace's due bank feeds (Sprint 33C). */
final class SyncBankFeeds implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, BankFeeds $feeds, Organisations $organisations): void
    {
        $due = DB::table('acc_bank_feed_runs')->where('group_id', $this->groupId)->where('next_run_at', '<=', now())->pluck('feed_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($due, $feeds): void {
            foreach (BankFeed::query()->whereIn('id', $due)->where('status', 'connected')->get() as $feed) {
                try {
                    $feeds->sync($feed);
                } catch (ProblemException) {
                    DB::table('acc_bank_feed_runs')->where('feed_id', $feed->id)->update(['next_run_at' => now()->addHours(BankFeeds::EVERY_HOURS)]);
                }
            }
        });
    }
}
