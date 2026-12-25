<?php

declare(strict_types=1);

namespace App\Modules\Drives\Providers;

use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Drives\Services\Drives;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** OneDrive and Google Drive (Sprint 45C, ADR-0129). */
final class DrivesServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Event::listen(InvoiceIssued::class, function (InvoiceIssued $e): void {
            $this->app->make(Drives::class)->invoiceIssued($e->groupId, $e->companyId, $e->invoiceId, $e->number, $e->kind);
        });
    }
}
