<?php

declare(strict_types=1);

namespace App\Modules\Assets\Providers;

use App\Modules\Assets\Console\RunAssetsDueCommand;
use App\Modules\Assets\Insights\AssetInsight;
use App\Modules\Assets\Privacy\TripsPersonalData;
use App\Modules\Assets\Services\Maintenance;
use App\Modules\Assets\Summaries\AssetSummary;
use App\Modules\Work\Events\JobClosed;
use App\Support\Insights\ModuleInsight;
use App\Support\Privacy\PersonalDataSources;
use App\Support\Summaries\RecordSummary;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Assets, maintenance and fleet (Sprint 41, ADR-0115 to ADR-0117). */
final class AssetsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([AssetSummary::class], RecordSummary::TAG);
        $this->app->tag([AssetInsight::class], ModuleInsight::TAG);
        $this->app->tag([TripsPersonalData::class], PersonalDataSources::TAG);
    }

    public function boot(): void
    {
        // PDFs take work to make; counted on their own so ordinary use never blocks them (Sprint 41C).
        RateLimiter::for('asset-files', fn (Request $r): Limit => Limit::perMinute(20)->by('asset-files:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        Event::listen(JobClosed::class, [Maintenance::class, 'jobClosed']);
        if ($this->app->runningInConsole()) {
            $this->commands([RunAssetsDueCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('assets:due')->dailyAt('06:50')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
