<?php

declare(strict_types=1);

namespace App\Modules\Billing\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Billing\Console\CheckWaitingPaymentsCommand;
use App\Modules\Billing\Console\InvoicesOverdueCommand;
use App\Modules\Billing\Console\MakeRepeatInvoicesCommand;
use App\Modules\Billing\Console\SendMonthlyStatementsCommand;
use App\Modules\Billing\Console\SendPaymentRemindersCommand;
use App\Modules\Billing\Contracts\BusinessDirectory;
use App\Modules\Billing\Contracts\InvoiceDrafts;
use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Billing\Insights\InvoiceInsight;
use App\Modules\Billing\Insights\QuoteInsight;
use App\Modules\Billing\Services\BillingClientOpenItems;
use App\Modules\Billing\Services\BillingClientTimeline;
use App\Modules\Billing\Services\BusinessLookup;
use App\Modules\Billing\Services\InvoiceDraftsService;
use App\Modules\Billing\Services\PublicQuotes;
use App\Modules\Billing\Services\QuoteSending;
use App\Modules\Billing\Services\SalesDocumentsService;
use App\Modules\Billing\Summaries\ClientMoneySummary;
use App\Modules\Billing\Summaries\InvoiceSummary;
use App\Modules\Billing\Summaries\QuoteSummary;
use App\Modules\Clients\Contracts\ClientOpenItems;
use App\Modules\Clients\Contracts\ClientTimelineSource;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Support\Insights\ModuleInsight;
use App\Support\Summaries\RecordSummary;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([BillingClientOpenItems::class], ClientOpenItems::TAG);
        $this->app->tag([ClientMoneySummary::class, QuoteSummary::class, InvoiceSummary::class], RecordSummary::TAG);
        $this->app->tag([QuoteInsight::class, InvoiceInsight::class], ModuleInsight::TAG);
        $this->app->tag([BillingClientTimeline::class], ClientTimelineSource::TAG);
        $this->app->bind(BusinessDirectory::class, BusinessLookup::class);
        $this->app->bind(InvoiceDrafts::class, InvoiceDraftsService::class);
        $this->app->bind(SalesDocuments::class, SalesDocumentsService::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SendPaymentRemindersCommand::class, SendMonthlyStatementsCommand::class, CheckWaitingPaymentsCommand::class, InvoicesOverdueCommand::class, MakeRepeatInvoicesCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('billing:reminders')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
            $schedule->command('billing:overdue')->dailyAt('06:20')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
            $schedule->command('billing:check-payments')->everyTenMinutes()->onOneServer()->withoutOverlapping();
            // Sprint 34C: monthly statements on each company's chosen day, in the morning.
            // Batch C (ADR-0171): repeating invoices, each morning in South Africa. Safe to run twice.
            $schedule->command('billing:repeat-invoices')->dailyAt('06:05')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
            $schedule->command('billing:send-statements')->dailyAt('07:40')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });
        Event::listen(ApprovalDecided::class, [QuoteSending::class, 'decided']);
        Event::listen(WhatsAppActionPressed::class, [PublicQuotes::class, 'fromWhatsApp']);
    }
}
