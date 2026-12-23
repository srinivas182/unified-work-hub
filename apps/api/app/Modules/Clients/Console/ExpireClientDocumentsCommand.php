<?php

declare(strict_types=1);

namespace App\Modules\Clients\Console;

use App\Modules\Clients\Jobs\ExpireClientDocuments;
use App\Modules\Clients\Models\ClientDocumentExpiry;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

final class ExpireClientDocumentsCommand extends Command
{
    protected $signature = 'clients:expire-documents';

    protected $description = 'Ask clients again for documents that ran out';

    public function handle(): int
    {
        $groups = ClientDocumentExpiry::query()->where('expires_on', '<=', Carbon::today()->toDateString())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            ExpireClientDocuments::dispatch((string) $groupId);
        }
        $this->info('Queued expired documents for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
