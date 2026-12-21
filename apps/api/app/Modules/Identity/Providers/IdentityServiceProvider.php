<?php

declare(strict_types=1);

namespace App\Modules\Identity\Providers;

use App\Modules\Identity\Http\Middleware\EnsureMember;
use App\Modules\Identity\Http\Middleware\EnsureSharedHost;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\MembershipContext;
use App\Support\Auth\Abilities;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->aliasMiddleware('member', EnsureMember::class);
        $router->aliasMiddleware('shared.host', EnsureSharedHost::class);

        $this->defineGates();

        RateLimiter::for('sign-up', fn (Request $r): Limit => Limit::perHour(5)->by('sign-up:'.$r->ip()));
        RateLimiter::for('sign-up-confirm', fn (Request $r): Limit => Limit::perMinutes(10, 10)->by('confirm:'.$r->ip()));
        RateLimiter::for('invitation-open', fn (Request $r): Limit => Limit::perMinute(30)->by('invite-open:'.$r->ip()));
        RateLimiter::for('invitations', fn (Request $r): Limit => Limit::perHour(100)->by('invites:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
    }

    /**
     * Access rules other modules ask through Laravel's gate, without reading
     * memberships (ADR-0018). Sprint 5 replaces these with permissions.
     */
    private function defineGates(): void
    {
        Gate::define(Abilities::MANAGE_GROUP, static function (User $user): bool {
            return in_array(app(MembershipContext::class)->roleIn($user->id), Membership::GROUP_LEVEL, true);
        });

        Gate::define(Abilities::MANAGE_COMPANY, static function (User $user, string $companyId): bool {
            $context = app(TenantContextManager::class)->current();
            if ($context === null || ! $context->canSeeCompany($companyId)) {
                return false;
            }
            $role = app(MembershipContext::class)->roleIn($user->id, $companyId);

            return in_array($role, [...Membership::GROUP_LEVEL, Membership::ROLE_COMPANY_ADMIN], true);
        });
    }
}
