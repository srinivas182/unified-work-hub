<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Data\SignInOutcome;
use App\Modules\Identity\Jobs\RecordFailedSignIn;
use App\Modules\Identity\Models\KnownDevice;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\SignInAttacked;
use App\Support\Http\ProblemException;
use App\Support\Identifiers\Identifier;
use App\Support\Security\HumanCheck;
use App\Support\Security\SecurityAlerts;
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

    /** Sprint 54A: one account, whatever the address, so a botnet can't take turns (ADR-0150). */
    private const MAX_PER_ACCOUNT = 10;

    private const ACCOUNT_WINDOW = 900;

    /** After this many misses on an account, ask for the human check (when HQ has set its keys). */
    private const CHECK_AFTER = 3;

    public function __construct(
        private UserDirectory $users,
        private MembershipContext $memberships,
    ) {}

    /**
     * @param  string|null  $deviceId  the browser's or phone's device id: a device this person signed in on before isn't held up by the account limit
     * @param  string|null  $humanCheck  the Turnstile token, when asked for
     * @param  bool  $canCheck  whether this app can show the human check (the web can; the phone app relies on the limits)
     */
    public function attempt(string $identifierInput, string $password, string $ip, ?string $deviceId = null, ?string $humanCheck = null, bool $canCheck = false): SignInOutcome
    {
        $identifier = Identifier::parse($identifierInput);
        $who = $identifier?->throttleKey() ?? hash('sha256', mb_strtolower(trim($identifierInput)));
        $idKey = 'sign-in:'.$who.'|'.$ip;
        $ipKey = 'sign-in-ip:'.$ip;
        $accountKey = 'sign-in-account:'.$who;

        foreach ([[$idKey, self::MAX_PER_IDENTIFIER], [$ipKey, self::MAX_PER_IP]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ProblemException::tooManyAttempts(RateLimiter::availableIn($key));
            }
        }

        $user = $identifier !== null ? $this->users->find($identifier) : null;
        // The person's own known device isn't slowed by misses from elsewhere, so attackers can't lock them out.
        $known = $user !== null && $deviceId !== null && strlen($deviceId) >= 32
            && KnownDevice::query()->where('user_id', $user->id)->where('device_hash', hash('sha256', $deviceId))->exists();
        if (! $known) {
            if (RateLimiter::tooManyAttempts($accountKey, self::MAX_PER_ACCOUNT)) {
                throw new ProblemException(429, 'account-attempts', 'Too many attempts on this account',
                    'We’ve paused sign-in for this account for a few minutes because of repeated wrong passwords. Try again shortly, or reset your password.',
                    ['retry_after' => RateLimiter::availableIn($accountKey)], ['Retry-After' => (string) RateLimiter::availableIn($accountKey)]);
            }
            if ($canCheck && RateLimiter::attempts($accountKey) >= self::CHECK_AFTER && HumanCheck::enabled() && ! HumanCheck::passes($humanCheck, $ip)) {
                throw new ProblemException(422, 'human-check', 'Quick check first',
                    'Please tick the box so we know it’s you and not a bot.', ['site_key' => HumanCheck::siteKey()]);
            }
        }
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
            if (! $known) {
                RateLimiter::hit($accountKey, self::ACCOUNT_WINDOW);
                if ($user !== null && RateLimiter::attempts($accountKey) === self::MAX_PER_ACCOUNT) {
                    // Told once per pause, after the response, so timing reveals nothing.
                    $u = $user;
                    SecurityAlerts::raise('sign_in.account_attacked', 'high', 'Sign-in paused for an account after repeated wrong passwords', ['user' => $user->id, 'misses' => self::MAX_PER_ACCOUNT]);
                    dispatch(function () use ($u): void {
                        if ($u->email !== null) {
                            $u->notify(new SignInAttacked);
                        }
                    })->afterResponse();
                }
            }

            $groupId = app(TenantContextManager::class)->current()?->groupId;
            if ($user !== null && ! $passwordOk && $groupId !== null) {
                // Recorded after the response is sent, so timing can't reveal that the account exists.
                RecordFailedSignIn::dispatchAfterResponse($groupId, $user->id, $user->name);
            }

            throw new ProblemException(422, 'sign-in-failed', 'Sign-in didn’t work',
                'That email or cell number and password don’t match an account in this workspace.');
        }

        RateLimiter::clear($idKey);
        RateLimiter::clear($accountKey);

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
