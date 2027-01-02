<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Providers;

use App\Modules\Approvals\Console\ChaseApprovalsCommand;
use App\Modules\Approvals\Contracts\ApprovalCover;
use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Approvals\Contracts\ApprovalsOverview;
use App\Modules\Approvals\Insights\ApprovalInsight;
use App\Modules\Approvals\Listeners\DecideFromWhatsApp;
use App\Modules\Approvals\Services\CoverSettings;
use App\Modules\Approvals\Services\Overview;
use App\Modules\Approvals\Services\RequestsForModules;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Support\Insights\ModuleInsight;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ApprovalsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ApprovalInsight::class], ModuleInsight::TAG);
        $this->app->bind(ApprovalsOverview::class, Overview::class);
        $this->app->bind(ApprovalRequests::class, RequestsForModules::class);
        $this->app->bind(ApprovalCover::class, CoverSettings::class);
    }

    public function boot(): void
    {
        Event::listen(WhatsAppActionPressed::class, DecideFromWhatsApp::class);

        RateLimiter::for('approval-links', fn (Request $r): array => [
            Limit::perMinute(30)->by('approval-links:'.$r->ip()),
            Limit::perMinute(10)->by('approval-link:'.hash('sha256', (string) $r->route('token'))),
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([ChaseApprovalsCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('approvals:chase')
                ->cron('*/'.max(1, (int) config('uwh.approvals.check_every_minutes')).' * * * *')
                ->onOneServer()->withoutOverlapping();
        });
    }
}
