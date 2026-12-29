<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Services\SiteIndustryPages;
use Illuminate\Console\Command;

/** A website page for each industry, from the industry packs (Sprint 55E). Existing pages are left alone. */
final class CreateIndustryPages extends Command
{
    protected $signature = 'hq:site-industry-pages {--publish : Publish them straight away instead of leaving drafts}';

    protected $description = 'Create a website page for each industry from the industry packs';

    public function handle(SiteIndustryPages $pages): int
    {
        $result = $pages->create((bool) $this->option('publish'));
        $this->info("Created {$result['created']}, left {$result['skipped']} that already exist.");

        return self::SUCCESS;
    }
}
