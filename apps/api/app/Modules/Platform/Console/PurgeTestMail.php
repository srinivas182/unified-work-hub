<?php

declare(strict_types=1);

namespace App\Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Deletes test-server copies of emails to made-up addresses after 7 days (2 Jan 2027). */
final class PurgeTestMail extends Command
{
    protected $signature = 'platform:purge-test-mail';

    protected $description = 'Delete test emails older than 7 days';

    public function handle(): int
    {
        // Across all workspaces on this server, as the table owner (the app role only sees one workspace).
        $gone = DB::connection('pgsql_owner')->table('platform_test_mail')->where('created_at', '<', now()->subDays(7))->delete();
        $this->info("Deleted {$gone} test emails.");

        return self::SUCCESS;
    }
}
