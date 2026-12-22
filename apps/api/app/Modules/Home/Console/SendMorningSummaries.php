<?php

declare(strict_types=1);

namespace App\Modules\Home\Console;

use App\Modules\Home\Jobs\SendMorningSummary;
use App\Modules\Home\Models\SummaryRoute;
use Illuminate\Console\Command;

final class SendMorningSummaries extends Command
{
    protected $signature = 'home:morning';

    protected $description = 'Send the morning summaries due this hour (weekdays, South African time)';

    public function handle(): int
    {
        $now = now((string) config('uwh.targets.timezone'));
        if ($now->isWeekend()) {
            return self::SUCCESS;
        }
        $today = $now->toDateString();
        $count = 0;
        SummaryRoute::query()->where('hour', '<=', $now->hour)
            ->where(fn ($q) => $q->whereNull('last_sent_on')->orWhere('last_sent_on', '<', $today))
            ->each(function (SummaryRoute $route) use ($today, &$count): void {
                SendMorningSummary::dispatch($route->group_id, $route->user_id);
                $route->forceFill(['last_sent_on' => $today])->save();
                $count++;
            });
        $this->info("Queued {$count} morning summaries.");

        return self::SUCCESS;
    }
}
