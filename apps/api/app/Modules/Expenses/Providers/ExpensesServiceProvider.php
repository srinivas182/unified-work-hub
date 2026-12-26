<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Expenses\Insights\ExpenseInsight;
use App\Modules\Expenses\Services\Claims;
use App\Support\Insights\ModuleInsight;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Expense claims (Sprint 43C, ADR-0123). */
final class ExpensesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ExpenseInsight::class], ModuleInsight::TAG);
    }

    public function boot(): void
    {
        Event::listen(ApprovalDecided::class, [Claims::class, 'decided']);
        // Reading a slip costs an AI call: 30 a minute per person is plenty for a pile of slips.
        RateLimiter::for('expense-receipts', fn (Request $request) => Limit::perMinute(30)->by('expense-receipts:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
