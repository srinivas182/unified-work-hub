<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Services\SiteEngine;
use Illuminate\Console\Command;

/** The AI content engine's morning run (Sprint 55D, ADR-0156): drafts for HQ to review, never published by itself. */
final class DraftSiteContent extends Command
{
    protected $signature = 'hq:draft-site-content';

    protected $description = 'Draft today’s website pages and blog posts for HQ to review';

    public function handle(SiteEngine $engine): int
    {
        $made = $engine->run();
        $this->info("Drafted {$made}.");

        return self::SUCCESS;
    }
}
