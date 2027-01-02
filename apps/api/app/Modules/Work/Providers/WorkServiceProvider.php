<?php

declare(strict_types=1);

namespace App\Modules\Work\Providers;

use App\Modules\Clients\Contracts\ClientOpenItems;
use App\Modules\Identity\Events\InvitationAccepted;
use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Work\Console\RunRecurringJobsCommand;
use App\Modules\Work\Console\SendKeyDateRemindersCommand;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Work\Events\JobClosed;
use App\Modules\Work\Insights\JobInsight;
use App\Modules\Work\Insights\KeyDateInsight;
use App\Modules\Work\Insights\MyWorkInsight;
use App\Modules\Work\Insights\ProjectInsight;
use App\Modules\Work\Listeners\AddMessageToJobHistory;
use App\Modules\Work\Listeners\ShareJobsWithNewGuest;
use App\Modules\Work\Listeners\TellWhoAskedForWorkOrder;
use App\Modules\Work\Services\JobDirectory;
use App\Modules\Work\Services\WorkClientOpenItems;
use App\Modules\Work\Setup\JobTypeSetupSection;
use App\Modules\Work\Summaries\ClientJobsSummary;
use App\Modules\Work\Summaries\JobSummary;
use App\Support\Insights\ModuleInsight;
use App\Support\Setup\SetupSection;
use App\Support\Summaries\RecordSummary;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class WorkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([WorkClientOpenItems::class], ClientOpenItems::TAG);
        $this->app->tag([JobSummary::class, ClientJobsSummary::class], RecordSummary::TAG);
        $this->app->tag([JobInsight::class, KeyDateInsight::class, ProjectInsight::class, MyWorkInsight::class], ModuleInsight::TAG);
        $this->app->tag([JobTypeSetupSection::class], SetupSection::TAG);
        $this->app->bind(Jobs::class, JobDirectory::class);
    }

    public function boot(): void
    {
        Event::listen(InvitationAccepted::class, ShareJobsWithNewGuest::class);
        Event::listen(MessageReceived::class, AddMessageToJobHistory::class);
        Event::listen(JobClosed::class, TellWhoAskedForWorkOrder::class);
        RateLimiter::for('jobs', fn (Request $r): Limit => Limit::perMinute(60)->by('jobs:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));

        if ($this->app->runningInConsole()) {
            $this->commands([RunRecurringJobsCommand::class, SendKeyDateRemindersCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('work:recurring')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
            // Key-date reminders go out in the morning, South African time (Sprint 27A).
            $schedule->command('work:key-dates')->dailyAt('07:00')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
    }
}
