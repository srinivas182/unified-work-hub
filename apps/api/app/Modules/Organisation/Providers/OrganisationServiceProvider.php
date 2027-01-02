<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Providers;

use App\Modules\Organisation\Console\GiveReadableAddresses;
use App\Modules\Organisation\Contracts\CompanyWording;
use App\Modules\Organisation\Contracts\CreditTopUps;
use App\Modules\Organisation\Contracts\Entitlements;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Contracts\WorkspaceMove;
use App\Modules\Organisation\Contracts\WorkspacePause;
use App\Modules\Organisation\Contracts\WorkspaceStage;
use App\Modules\Organisation\Contracts\WorkspaceState;
use App\Modules\Organisation\Events\GroupCreated;
use App\Modules\Organisation\Jobs\HoldWhileQuarantined;
use App\Modules\Organisation\Listeners\QueueDirectorySync;
use App\Modules\Organisation\Services\AiCredits;
use App\Modules\Organisation\Services\CompanyModules;
use App\Modules\Organisation\Services\DomainTenantResolver;
use App\Modules\Organisation\Services\GroupMoveState;
use App\Modules\Organisation\Services\GroupStage;
use App\Modules\Organisation\Services\GroupStatusService;
use App\Modules\Organisation\Services\OrganisationService;
use App\Modules\Organisation\Services\PackageEntitlements;
use App\Modules\Organisation\Services\PackageSendingTrust;
use App\Modules\Organisation\Services\Subscription;
use App\Modules\Organisation\Services\WordingForModules;
use App\Modules\Organisation\Setup\CompanySetupSection;
use App\Support\Ai\AiAllowance;
use App\Support\Modules\ModuleSwitches;
use App\Support\Security\SendingTrust;
use App\Support\Setup\SetupSection;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Bus\Dispatcher;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class OrganisationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([CompanySetupSection::class], SetupSection::TAG);
        $this->app->scoped(Organisations::class, OrganisationService::class);
        $this->app->bind(CompanyWording::class, WordingForModules::class);
        $this->app->scoped(PackageEntitlements::class);
        $this->app->bind(Entitlements::class, PackageEntitlements::class);
        $this->app->bind(SendingTrust::class, PackageSendingTrust::class);
        $this->app->bind(CreditTopUps::class, Subscription::class);
        $this->app->bind(AiAllowance::class, AiCredits::class); // R2: each AI request uses one of the workspace's credits
        $this->app->bind(WorkspacePause::class, GroupStatusService::class);
        $this->app->bind(WorkspaceState::class, GroupStatusService::class);
        // Per request (rows are remembered), so a switch never leaks between requests or jobs.
        $this->app->scoped(CompanyModules::class);
        $this->app->scoped(ModuleSwitches::class, fn ($app): CompanyModules => $app->make(CompanyModules::class));
        $this->app->singleton(TenantResolver::class, DomainTenantResolver::class);
        $this->app->bind(WorkspaceMove::class, GroupMoveState::class);
        $this->app->bind(WorkspaceStage::class, GroupStage::class);
    }

    public function boot(): void
    {
        // Sprint 31C: background work for a quarantined workspace waits (every job passes this pipe).
        $this->app->make(Dispatcher::class)->pipeThrough([HoldWhileQuarantined::class]);

        Event::listen(GroupCreated::class, QueueDirectorySync::class);
        if ($this->app->runningInConsole()) {
            $this->commands([GiveReadableAddresses::class]);
        }

        RateLimiter::for('uploads', fn (Request $r): Limit => Limit::perHour(30)->by('uploads:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('domains', fn (Request $r): Limit => Limit::perMinute(10)->by('domains:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
    }
}
