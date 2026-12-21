<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Requests\ForgotPasswordInput;
use App\Modules\Identity\Http\Requests\ResetPasswordInput;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\ResetPassword;
use App\Modules\Identity\Services\MembershipContext;
use App\Modules\Identity\Services\MobileTokenService;
use App\Modules\Identity\Services\UserDirectory;
use App\Modules\Identity\Services\WebUrl;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Identifiers\Identifier;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

final readonly class PasswordResetController
{
    public function __construct(
        private UserDirectory $users,
        private MembershipContext $memberships,
        private Organisations $organisations,
    ) {}

    /**
     * Ask for a password reset link.
     *
     * Always answers the same way, so it can't be used to find accounts.
     *
     * @unauthenticated
     *
     * @response 202 array{status: 'check_email'}
     */
    public function forgot(ForgotPasswordInput $request): JsonResponse
    {
        $identifier = Identifier::parse($request->string('email')->value());
        $key = 'forgot-password:'.($identifier?->throttleKey() ?? 'invalid');

        if (! RateLimiter::tooManyAttempts($key, 3) && $identifier !== null) {
            RateLimiter::hit($key, 900);
            $user = $this->users->find($identifier);

            if ($user !== null && $this->memberships->isMember($user->id)) {
                $host = $request->getHost();
                /** @var PasswordBroker $broker */
                $broker = Password::broker();
                $token = $broker->createToken($user);
                $user->notify((new ResetPassword(WebUrl::to($host, 'reset-password', ['token' => $token, 'email' => (string) $user->email])))
                    ->withBrand($this->organisations->mailBrand()));
            }
        }

        return response()->json(['status' => 'check_email'], 202);
    }

    /**
     * Choose a new password.
     *
     * Signs the person out everywhere else.
     *
     * @unauthenticated
     */
    public function reset(ResetPasswordInput $request, MobileTokenService $tokens): JsonResponse
    {
        $status = Password::broker()->reset(
            $request->only('email', 'password', 'token'),
            function (User $user, string $password) use ($tokens): void {
                $user->forceFill(['password' => $password, 'remember_token' => null])->save();
                $tokens->revokeAllForUser($user->id);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw new ProblemException(422, 'reset-failed', 'That link didn’t work',
                'The reset link is wrong or has expired. Ask for a new one.');
        }

        return response()->json(['status' => 'password_reset']);
    }
}
