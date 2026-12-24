<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Services\Privacy\PrivacyRequests;
use Illuminate\Console\Command;

/** Deletes "download my data" copies older than seven days (Sprint 31D). */
final class PurgePrivacyExports extends Command
{
    protected $signature = 'identity:purge-privacy-exports';

    protected $description = 'Delete copies of people’s data older than seven days';

    public function handle(PrivacyRequests $requests): int
    {
        $this->info('Deleted '.$requests->purgeExpired().' old copies.');

        return self::SUCCESS;
    }
}
