<?php

declare(strict_types=1);

namespace App\Modules\Credits\Jobs;

use App\Modules\Credits\Models\Wallet;
use App\Modules\Credits\Notifications\CreditStatement;
use App\Modules\Credits\Services\Credits;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;

/** Last month's statement for one workspace, to its owners (Sprint 29D). */
final class SendStatement implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId.Carbon::now(Credits::TZ)->format('Y-m');
    }

    public function handle(TenantContextManager $tenancy, Organisations $organisations, Credits $credits, People $people): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($credits, $people, $organisations): void {
            $month = Carbon::now(Credits::TZ)->subMonthNoOverflow()->format('Y-m');
            $list = [];
            foreach (Wallet::query()->get() as $w) {
                $s = $credits->statementForSystem($w->id, $month);
                $messages = (int) array_sum(array_column($s['by_category'], 'messages'));
                if ($messages === 0 && $s['topups'] === 0 && $s['moved'] === 0) {
                    continue;
                }
                $list[] = ['wallet' => (string) $s['wallet'], 'month' => (string) $s['month'], 'opening' => (int) $s['opening'], 'closing' => (int) $s['closing'],
                    'topups' => (int) $s['topups'], 'spent' => (int) array_sum(array_column($s['by_category'], 'spent')), 'messages' => $messages, 'csv' => Credits::csv($s)];
            }
            if ($list !== []) {
                $people->notify($people->withRole('group_owner', null), new CreditStatement($list[0]['month'], $list, $organisations->currentGroup()->primaryHost ?? ''));
            }
        });
    }
}
