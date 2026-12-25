<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\MembershipContext;
use App\Modules\Identity\Services\MobileTokenService;
use App\Modules\Identity\Services\TwoFactorPolicy;
use App\Modules\Identity\Services\WebSession;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleRegistry;
use App\Support\Security\ApiKeyCaller;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `member`, after `tenant` and `auth:sanctum`.
 *
 * - The session or token must belong to this workspace (sessions and tokens
 *   are bound to the group they were created for).
 * - The person must have an active membership here; the tenant context is
 *   narrowed to the companies they may see.
 * - A partner's API key (Sprint 45B, ADR-0128) reaches only the routes its
 *   scopes open, in its own company, with its maker's permissions.
 * - People who still have to set up two-step sign-in can only reach set-up.
 */
final readonly class EnsureMember
{
    /** Routes reachable while two-step set-up is still required. */
    private const SETUP_ROUTES = [
        'api.v1.me.show',
        'api.v1.auth.sign-out',
        'api.v1.auth.mobile.sign-out',
        'api.v1.me.two-factor.*',
    ];

    public function __construct(
        private MembershipContext $memberships,
        private TwoFactorPolicy $twoFactor,
        private TenantContextManager $tenancy,
        private ModuleRegistry $modules,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $groupId = $request->attributes->get('uwh.group_id');

        if (! $user instanceof User || ! is_string($groupId)) {
            throw new AuthenticationException;
        }

        $caller = $request->attributes->get(ApiKeyCaller::ATTRIBUTE);
        if ($caller instanceof ApiKeyCaller) {
            return $this->asApiKey($request, $next, $user, $groupId, $caller);
        }

        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            if (! $token->can(MobileTokenService::groupAbility($groupId))) {
                throw new AuthenticationException;
            }
            $setupOnly = $token->can(MobileTokenService::ABILITY_SETUP_ONLY);
        } else {
            if ($request->session()->get(WebSession::GROUP) !== $groupId) {
                throw new AuthenticationException;
            }
            $setupOnly = (bool) $request->session()->get(WebSession::SETUP_ONLY, false);
        }

        if (! $this->memberships->applyFor($user->id)) {
            throw new ProblemException(403, 'not-a-member', 'No access to this workspace',
                'Your account isn’t part of this workspace any more. Ask an admin to invite you again.');
        }

        // A session started during the grace period loses access once it ends.
        $setupOnly = $setupOnly || $this->twoFactor->setupRequiredNow($user);

        if ($setupOnly && ! $request->routeIs(...self::SETUP_ROUTES)) {
            throw new ProblemException(403, 'two-factor-setup-required', 'Set up two-step sign-in first',
                'This workspace requires two-step sign-in. Set it up to continue.');
        }

        return $next($request);
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    private function asApiKey(Request $request, Closure $next, User $user, string $groupId, ApiKeyCaller $caller): Response
    {
        if ($caller->groupId !== $groupId || $caller->userId !== $user->id) {
            throw new AuthenticationException;
        }
        $scope = $this->modules->publicRoutes()[(string) $request->route()?->getName()] ?? null;
        if ($scope === null) {
            throw new ProblemException(403, 'not-in-public-api', 'Not open to API keys',
                'This part of the API isn’t open to API keys. See the API guide for what keys can reach.');
        }
        if (! in_array($scope, $caller->scopes, true)) {
            throw new ProblemException(403, 'missing-scope', 'This key can’t do that',
                "The key needs the “{$scope}” scope. An owner can make a key with it in Settings → Developers.");
        }
        if (! $this->memberships->applyFor($user->id)) {
            throw new ProblemException(403, 'key-owner-left', 'This key no longer works',
                'The person who made this key isn’t part of the workspace any more. Make a new key.');
        }
        $context = $this->tenancy->current();
        if ($context === null || ! in_array($caller->companyId, $context->companyIds, true)) {
            throw new ProblemException(403, 'key-owner-left', 'This key no longer works',
                'The person who made this key can’t see this company any more. Make a new key.');
        }
        $this->tenancy->set(new TenantContext($groupId, [$caller->companyId], $user->id,
            array_values(array_intersect($context->guestCompanyIds, [$caller->companyId])), $context->grantIds));

        $asked = $request->input('company_id');
        if ($asked !== null && $asked !== $caller->companyId) {
            throw new ProblemException(403, 'other-company', 'This key is for another company',
                'Each key works for one company. Leave out company_id, or use the key for that company.');
        }
        if ($asked === null) {
            $request->merge(['company_id' => $caller->companyId]);
        }

        return $next($request);
    }
}
