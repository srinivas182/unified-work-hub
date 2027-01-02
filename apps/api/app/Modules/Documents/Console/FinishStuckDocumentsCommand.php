<?php

declare(strict_types=1);

namespace App\Modules\Documents\Console;

use App\Modules\Documents\Jobs\FinishSignedDocument;
use App\Modules\Documents\Models\Document;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Console\Command;

/** Signed by everyone but not finished after 15 minutes (every try failed): start the finishing job again. */
final class FinishStuckDocumentsCommand extends Command
{
    protected $signature = 'documents:finish-stuck';

    protected $description = 'Finish documents everyone has signed whose signed copy was never made';

    public function handle(Organisations $organisations, TenantContextManager $tenancy): int
    {
        $count = 0;
        foreach ($organisations->groupIdsOnThisServer() as $groupId) {
            $companies = $tenancy->run(new TenantContext($groupId), fn (): array => $organisations->companyIds());
            $ids = $tenancy->run(new TenantContext($groupId, $companies), fn () => Document::query()->where('status', 'completing')
                ->where('updated_at', '<', now()->subMinutes(15))->limit(200)->pluck('id')->all());
            foreach ($ids as $id) {
                FinishSignedDocument::dispatch($groupId, (string) $id);
                $count++;
            }
        }
        $this->info("Started finishing {$count} documents again.");

        return self::SUCCESS;
    }
}
