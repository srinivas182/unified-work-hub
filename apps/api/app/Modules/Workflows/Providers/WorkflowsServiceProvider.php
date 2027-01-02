<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Work\Events\JobClosed;
use App\Modules\Work\Events\JobCreated;
use App\Modules\Work\Events\JobPriorityChanged;
use App\Modules\Work\Events\JobStatusChanged;
use App\Modules\Work\Events\JobTaskDone;
use App\Modules\Workflows\Console\WakeWorkflows;
use App\Modules\Workflows\Contracts\WorkflowStarters;
use App\Modules\Workflows\Insights\WorkflowInsight;
use App\Modules\Workflows\Listeners\ModuleTriggers;
use App\Modules\Workflows\Listeners\WorkflowEvents;
use App\Modules\Workflows\Services\StartersForModules;
use App\Modules\Workflows\Setup\WorkflowSetupSection;
use App\Support\Insights\ModuleInsight;
use App\Support\Setup\SetupSection;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class WorkflowsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([WorkflowInsight::class], ModuleInsight::TAG);
        $this->app->tag([WorkflowSetupSection::class], SetupSection::TAG);
        $this->app->bind(WorkflowStarters::class, StartersForModules::class);
    }

    public function boot(): void
    {
        Event::listen(JobCreated::class, [WorkflowEvents::class, 'created']);
        Event::listen(JobStatusChanged::class, [WorkflowEvents::class, 'statusChanged']);
        Event::listen(JobPriorityChanged::class, [WorkflowEvents::class, 'priorityChanged']);
        Event::listen(JobClosed::class, [WorkflowEvents::class, 'closed']);
        Event::listen(JobTaskDone::class, [WorkflowEvents::class, 'taskDone']);
        Event::listen(ApprovalDecided::class, [WorkflowEvents::class, 'approval']);
        // R4: invoices, payments, leave, expenses, deals, clients and more start workflows.
        foreach (ModuleTriggers::events() as $event => $method) {
            Event::listen($event, [ModuleTriggers::class, $method]);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([WakeWorkflows::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('workflows:wake')->everyMinute()->onOneServer()->withoutOverlapping();
        });
    }
}
