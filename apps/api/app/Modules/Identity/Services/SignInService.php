<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Data\SignInOutcome;
use App\Modules\Identity\Jobs\RecordFailedSignIn;
use App\Modules\Identity\Models\User;
use App\Support\Http\ProblemException;
use App\Support\Identifiers\Identifier;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checks a password for the current workspace, shared by web and mobile.
 *
 * Every failure gives the same answer and takes about the same time, whether
 * the account doesn't exist, the password is wrong, or the person isn't part
 * of this workspace, so the form can't be used to discover accounts.
 */
final readonly class SignInService
{
    private const MAX_PER_IDENTIFIER = 5;

    private const MAX_PER_IP = 30;

    public function __construct(
        private UserDirectory $users,
        private MembershipContext $memberships,
    ) {}

    public function attempt(string $identifierInput, string $password, string $ip): SignInOutcome
    {
        $identifier = Identifier::parse($identifierInput);
        $idKey = 'sign-in:'.($identifier?->throttleKey() ?? hash('sha256', $identifierInput)).'|'.$ip;
        $ipKey = 'sign-in-ip:'.$ip;

        foreach ([[$idKey, self::MAX_PER_IDENTIFIER], [$ipKey, self::MAX_PER_IP]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ProblemException::tooManyAttempts(RateLimiter::availableIn($key));
            }
        }

        $user = $identifier !== null ? $this->users->find($identifier) : null;
        // Hash something even when there is no account, so timing reveals nothing.
        $passwordOk = Hash::check($password, $user->password ?? self::dummyHash());

        // Only after the right password: telling someone they're waiting reveals nothing new.
        if ($user !== null && $passwordOk && ! $this->memberships->isMember($user->id) && $this->memberships->isPending($user->id)) {
            throw new ProblemException(403, 'waiting-for-approval', 'Waiting for approval',
                'An admin still needs to approve your request to join. You’ll be able to sign in once they do.');
        }

        if ($user === null || ! $passwordOk || ! $this->memberships->isMember($user->id)) {
            RateLimiter::hit($idKey, 60);
            RateLimiter::hit($ipKey, 600);

            $groupId = app(TenantContextManager::class)->current()?->groupId;
            if ($user !== null && ! $passwordOk && $groupId !== null) {
                // Recorded after the response is sent, so timing can't reveal that the account exists.
                RecordFailedSignIn::dispatchAfterResponse($groupId, $user->id, $user->name);
            }

            throw new ProblemException(422, 'sign-in-failed', 'Sign-in didn’t work',
                'That email or cell number and password don’t match an account in this workspace.');
        }

        RateLimiter::clear($idKey);

        // Sprint 45C: people in the company's sign-in domains use company sign-in (checked after the password, so nothing is revealed).
        if (app(SingleSignOn::class)->blocks($user)) {
            throw new ProblemException(403, 'use-company-sign-in', 'Use your company sign-in',
                'Your company signs you in through its own account. Choose “'.(app(SingleSignOn::class)->buttonLabel() ?? 'Company sign-in').'” on the sign-in page.');
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $password])->save();
        }

        return new SignInOutcome($user, $this->nextStep($user));
    }

    public function nextStep(User $user): string
    {
        if ($user->hasTwoFactor()) {
            return SignInOutcome::TWO_FACTOR_REQUIRED;
        }

        return app(TwoFactorPolicy::class)->setupRequiredNow($user)
            ? SignInOutcome::TWO_FACTOR_SETUP_REQUIRED
            : SignInOutcome::SIGNED_IN;
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('uwh-timing-equaliser');
    }
}
