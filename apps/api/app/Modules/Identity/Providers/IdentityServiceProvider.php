<?php

declare(strict_types=1);

namespace App\Modules\Identity\Providers;

use App\Modules\Identity\Console\CreateAcceptanceWorkspace;
use App\Modules\Identity\Console\CreateLoadTestWorkspace;
use App\Modules\Identity\Console\CreateSampleGroupOwner;
use App\Modules\Identity\Console\PurgePrivacyExports;
use App\Modules\Identity\Console\ReportAllUsage;
use App\Modules\Identity\Console\SetSampleAccountsPassword;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\AccessGrants;
use App\Modules\Identity\Contracts\ActingTokens;
use App\Modules\Identity\Contracts\Invitations;
use App\Modules\Identity\Contracts\People;
use App\Modules\Identity\Http\Middleware\EnsureMember;
use App\Modules\Identity\Http\Middleware\EnsureSharedHost;
use App\Modules\Identity\Jobs\ReportUsage;
use App\Modules\Identity\Listeners\EndLeaverAccess;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\Channels\ExpoPushChannel;
use App\Modules\Identity\Privacy\IdentityPersonalData;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Roles\RoleCatalogue;
use App\Modules\Identity\Services\AccessGrantService;
use App\Modules\Identity\Services\AccessService;
use App\Modules\Identity\Services\ActingTokenService;
use App\Modules\Identity\Services\GuestInviter;
use App\Modules\Identity\Services\PeopleDirectory;
use App\Modules\Identity\Services\TwoFactorPolicy;
use App\Modules\Staff\Events\StaffLeaving;
use App\Modules\Staff\Events\StaffLeft;
use App\Support\Modules\ModuleRegistry;
use App\Support\Privacy\PersonalDataSources;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([IdentityPersonalData::class], PersonalDataSources::TAG);
        $this->app->singleton(RoleCatalogue::class);
        // Once per request or job; Octane and queue workers reset scoped bindings.
        $this->app->scoped(PermissionResolver::class);
        $this->app->scoped(TwoFactorPolicy::class);
        $this->app->bind(Access::class, AccessService::class);
        $this->app->bind(ActingTokens::class, ActingTokenService::class);
        $this->app->bind(AccessGrants::class, AccessGrantService::class);
        $this->app->bind(People::class, PeopleDirectory::class);
        $this->app->bind(Invitations::class, GuestInviter::class);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('member', EnsureMember::class);
        $router->aliasMiddleware('shared.host', EnsureSharedHost::class);

        $this->defineGates();

        // 'push' in a notification's via(): phones, through Expo (Sprint 9).
        Notification::resolved(static function (ChannelManager $channels): void {
            $channels->extend('push', fn ($app) => $app->make(ExpoPushChannel::class));
        });

        // Leavers (Staff "last day"): access to the company ends when the last day is over.
        Event::listen(StaffLeaving::class, [EndLeaverAccess::class, 'leaving']);
        Event::listen(StaffLeft::class, [EndLeaverAccess::class, 'left']);

        // Seat counts follow membership changes (debounced by ReportUsage being unique).
        $report = static fn (Membership $m) => ReportUsage::dispatch($m->group_id)->afterCommit();
        Membership::saved($report);
        Membership::deleted($report);

        if ($this->app->runningInConsole()) {
            $this->commands([CreateLoadTestWorkspace::class, CreateAcceptanceWorkspace::class,
                SetSampleAccountsPassword::class, CreateSampleGroupOwner::class, PurgePrivacyExports::class, ReportAllUsage::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('identity:report-usage')->hourly()->onOneServer()->withoutOverlapping();
            $schedule->command('identity:purge-privacy-exports')->dailyAt('02:50')->timezone('Africa/Johannesburg')->onOneServer()->withoutOverlapping();
        });

        RateLimiter::for('sign-up', fn (Request $r): Limit => Limit::perHour(5)->by('sign-up:'.$r->ip()));
        RateLimiter::for('demo', fn (Request $r): Limit => Limit::perHour(5)->by('demo:'.$r->ip()));
        RateLimiter::for('website-bot', fn (Request $r): Limit => Limit::perHour(40)->by('website-bot:'.$r->ip()));
        RateLimiter::for('sign-up-confirm', fn (Request $r): Limit => Limit::perMinutes(10, 10)->by('confirm:'.$r->ip()));
        RateLimiter::for('invitation-open', fn (Request $r): Limit => Limit::perMinute(30)->by('invite-open:'.$r->ip()));
        RateLimiter::for('bulk-invitations', fn (Request $r): Limit => Limit::perHour(10)->by('bulk-invites:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('invitations', fn (Request $r): Limit => Limit::perHour(100)->by('invites:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
    }

    /**
     * The permission engine behind Laravel's gate (ADR-0020). Any ability
     * written as `module.resource.action` and declared in a module manifest
     * is answered here, so other modules authorise with
     * `Gate::authorize('organisation.company.manage', $companyId)` without
     * reading memberships. A company id the person can't see is always denied.
     */
    private function defineGates(): void
    {
        Gate::before(static function (User $user, string $ability, array $arguments): ?bool {
            if (! app(ModuleRegistry::class)->hasPermission($ability)) {
                return null;
            }
            $companyId = $arguments[0] ?? null;
            if ($companyId !== null && ! is_string($companyId)) {
                return false;
            }
            if ($companyId !== null && app(TenantContextManager::class)->current()?->canSeeCompany($companyId) !== true) {
                return false;
            }

            return app(PermissionResolver::class)->for((string) $user->id)->allows($ability, $companyId);
        });
    }
}
