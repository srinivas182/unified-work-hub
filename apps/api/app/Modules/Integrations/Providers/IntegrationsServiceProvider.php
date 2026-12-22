<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Providers;

use App\Modules\Integrations\Console\SyncPlatformKeys;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Integrations\Contracts\IntegrationConnections;
use App\Modules\Integrations\Contracts\PaymentLinks;
use App\Modules\Integrations\Services\CompanyMailer;
use App\Modules\Integrations\Services\ConnectionDirectory;
use App\Modules\Integrations\Services\PaymentGateways;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class IntegrationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IntegrationConnections::class, ConnectionDirectory::class);
        $this->app->bind(CompanyMail::class, CompanyMailer::class);
        $this->app->bind(PaymentLinks::class, PaymentGateways::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SyncPlatformKeys::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            if ((string) config('uwh.control_plane.key') !== '') {
                $schedule->command('integrations:platform-keys')->everyTenMinutes()->withoutOverlapping();
            }
        });
    }
}
