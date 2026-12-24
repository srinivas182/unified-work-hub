<?php

declare(strict_types=1);

namespace App\Modules\Setup\Console;

use App\Modules\Organisation\Contracts\WorkspacePause;
use App\Modules\Setup\Services\GettingStarted;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PauseDemosCommand extends Command
{
    protected $signature = 'setup:pause-demos';

    protected $description = 'Pause demo hubs from the website that nobody kept within three days';

    public function handle(WorkspacePause $pause): int
    {
        $due = DB::table('setup_demo_due')->where('pause_on', '<=', Carbon::now(GettingStarted::TZ)->toDateString())->pluck('group_id');
        foreach ($due as $group) {
            $pause->pause((string) $group, 'Demo hub from the website that nobody kept.');
            DB::table('setup_demo_due')->where('group_id', $group)->delete();
        }
        $this->info('Paused '.count($due).' demo hubs.');

        return self::SUCCESS;
    }
}
