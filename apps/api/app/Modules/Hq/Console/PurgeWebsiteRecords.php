<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Models\HqDemoRequest;
use App\Modules\Hq\Models\HqWebsiteQuestion;
use Illuminate\Console\Command;

/** POPIA: demo bookings go 90 days after the day; old questions nobody repeated go after a year (Sprint 30E). */
final class PurgeWebsiteRecords extends Command
{
    protected $signature = 'hq:purge-website';

    protected $description = 'Delete old demo bookings and stale website questions';

    public function handle(): int
    {
        $demos = HqDemoRequest::query()->where('day', '<', now('Africa/Johannesburg')->subDays(90)->toDateString())->delete();
        $questions = HqWebsiteQuestion::query()->where('last_asked_at', '<', now()->subYear())->delete();
        $this->info("Deleted {$demos} demo bookings and {$questions} old questions.");

        return self::SUCCESS;
    }
}
