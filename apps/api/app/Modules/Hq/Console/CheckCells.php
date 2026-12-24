<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Services\StatusPage;
use Illuminate\Console\Command;

/** Checks every cell and republishes the status page (Sprint 31B), every minute. */
final class CheckCells extends Command
{
    protected $signature = 'hq:check-cells';

    protected $description = 'Check each cell’s health and publish the status page';

    public function handle(StatusPage $status): int
    {
        $up = $status->check();
        $status->publish();
        $this->info("{$up} cells answered.");

        return self::SUCCESS;
    }
}
