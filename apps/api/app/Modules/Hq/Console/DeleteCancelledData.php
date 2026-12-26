<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Services\CancelledData;
use Illuminate\Console\Command;

/** POPIA (Sprint 53I, ADR-0149): emails, then deletes cancelled workspaces 90 days on, while HQ's switch is on. Runs daily. */
final class DeleteCancelledData extends Command
{
    protected $signature = 'hq:delete-cancelled-data';

    protected $description = 'Email and then delete workspaces cancelled 90 days ago (when switched on in HQ)';

    public function handle(CancelledData $data): int
    {
        $out = $data->run();
        if (! $out['on']) {
            $this->info('Switched off in HQ: nothing emailed or deleted.');

            return self::SUCCESS;
        }
        $this->info("Emailed {$out['warned']} first notices and {$out['final']} last reminders; deleted {$out['deleted']} workspaces.");
        if ($out['failed'] !== []) {
            $this->warn('Couldn’t finish for '.count($out['failed']).' workspaces; tried again tomorrow.');
        }

        return self::SUCCESS;
    }
}
