<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\MembershipContext;
use App\Modules\Identity\Services\MobileTokenService;
use App\Modules\Identity\Services\TwoFactorPolicy;
use App\Modules\Identity\Services\WebSession;
use App\Support\Http\ProblemException;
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
}
