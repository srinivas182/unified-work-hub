<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Data\SignInOutcome;
use App\Modules\Identity\Models\GroupPolicy;
use App\Modules\Identity\Models\User;
use App\Support\Http\ProblemException;
use App\Support\Identifiers\Identifier;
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

        if ($user === null || ! $passwordOk || ! $this->memberships->isMember($user->id)) {
            RateLimiter::hit($idKey, 60);
            RateLimiter::hit($ipKey, 600);

            throw new ProblemException(422, 'sign-in-failed', 'Sign-in didn’t work',
                'That email or cell number and password don’t match an account in this workspace.');
        }

        RateLimiter::clear($idKey);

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

        $required = GroupPolicy::query()->value('require_two_factor') === true;

        return $required ? SignInOutcome::TWO_FACTOR_SETUP_REQUIRED : SignInOutcome::SIGNED_IN;
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('uwh-timing-equaliser');
    }
}
