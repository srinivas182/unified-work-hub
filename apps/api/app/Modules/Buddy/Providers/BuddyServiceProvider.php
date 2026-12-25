<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Providers;

use App\Modules\Buddy\Console\ExportActionsCommand;
use App\Modules\Buddy\Services\ActionCatalogue;
use Illuminate\Support\ServiceProvider;

/** My Buddy (Sprint 47B, ADR-0136). */
final class BuddyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ActionCatalogue::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ExportActionsCommand::class]);
        }
    }
}
