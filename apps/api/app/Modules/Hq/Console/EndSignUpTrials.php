<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Services\SignUpSettings;
use Illuminate\Console\Command;

final class EndSignUpTrials extends Command
{
    protected $signature = 'hq:end-sign-up-trials';

    protected $description = 'Move sign-up trials that have ended to the after-trial package';

    public function handle(SignUpSettings $signUps): int
    {
        $this->info('Moved '.$signUps->endTrials().' ended trials.');

        return self::SUCCESS;
    }
}
