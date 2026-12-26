<?php

declare(strict_types=1);

namespace App\Modules\Documents\Providers;

use App\Modules\Documents\Contracts\DocumentsOverview;
use App\Modules\Documents\Insights\DocumentInsight;
use App\Modules\Documents\Services\DocumentsOverviewService;
use App\Support\Insights\ModuleInsight;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class DocumentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([DocumentInsight::class], ModuleInsight::TAG);
        $this->app->bind(DocumentsOverview::class, DocumentsOverviewService::class);
    }

    public function boot(): void
    {
        // The signing page is public: limit by link and by address.
        RateLimiter::for('signing', fn (Request $r): array => [
            Limit::perMinute(30)->by('signing:'.$r->ip()),
            Limit::perMinute(20)->by('signing-link:'.hash('sha256', (string) $r->route('token'))),
        ]);
    }
}
