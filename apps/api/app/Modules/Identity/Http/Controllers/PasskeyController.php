<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Data\SignInOutcome;
use App\Modules\Identity\Http\Presenters\AccountPresenter;
use App\Modules\Identity\Http\Requests\PasswordConfirmationInput;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\MembershipContext;
use App\Modules\Identity\Services\PasskeyService;
use App\Modules\Identity\Services\SingleSignOn;
use App\Modules\Identity\Services\WebSession;
use App\Support\Features\FeatureFlags;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Passkeys: add, list and remove them, and sign in with one (ADR-0039). */
final readonly class PasskeyController
{
    public function __construct(private PasskeyService $passkeys) {}

    /**
     * Your passkeys.
     *
     * @response array{data: list<array{id: string, name: string, this_address: bool, created_at: string, last_used_at: string|null}>}
     */
    public function index(Request $request): JsonResponse
    {
        self::assertOn($request);

        return response()->json(['data' => $this->passkeys->list(self::user($request), $request->getHost())]);
    }

    /**
     * Start adding a passkey.
     *
     * Needs your password, like other security changes.
     */
    public function options(PasswordConfirmationInput $request): JsonResponse
    {
        self::assertOn($request);

        return response()->json(['data' => $this->passkeys->registrationOptions(self::user($request), $request->getHost())]);
    }

    /** Save a passkey after your device has made it. */
    public function store(Request $request): JsonResponse
    {
        self::assertOn($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'credential' => ['required', 'array'],
        ]);
        /** @var array<string, mixed> $credential */
        $credential = $data['credential'];
        $passkey = $this->passkeys->register(self::user($request), $credential, (string) $data['name'], $request->getHost());

        return response()->json(['data' => ['id' => $passkey->id, 'name' => $passkey->name]], 201);
    }

    public function destroy(Request $request, string $passkey): JsonResponse
    {
        $this->passkeys->remove(self::user($request), $passkey);

        return response()->json(null, 204);
    }

    /**
     * Start signing in with a passkey (web).
     *
     * @unauthenticated
     */
    public function signInOptions(Request $request): JsonResponse
    {
        self::assertOn($request);

        return response()->json(['data' => $this->passkeys->signInOptions($request->getHost())]);
    }

    /**
     * Sign in with a passkey (web).
     *
     * The device checks it's you, so no separate code is asked for.
     *
     * @unauthenticated
     */
    public function signIn(Request $request, MembershipContext $memberships, WebSession $session): JsonResponse
    {
        self::assertOn($request);
        $data = $request->validate([
            'ticket' => ['required', 'string', 'max:100'],
            'credential' => ['required', 'array'],
        ]);
        $key = 'passkey-sign-in-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            throw ProblemException::tooManyAttempts(RateLimiter::availableIn($key));
        }
        /** @var array<string, mixed> $credential */
        $credential = $data['credential'];
        $user = $this->passkeys->signIn((string) $data['ticket'], $credential, $request->getHost());
        if ($user === null || ! $memberships->isMember($user->id)) {
            RateLimiter::hit($key, 600);

            throw new ProblemException(422, 'sign-in-failed', 'Sign-in didn’t work', 'That passkey didn’t work for this workspace. Sign in with your email and password instead.');
        }

        if (app(SingleSignOn::class)->blocks($user)) {
            throw new ProblemException(403, 'use-company-sign-in', 'Use your company sign-in', 'Your company signs you in through its own account. Choose company sign-in on the sign-in page.');
        }

        $session->login($request, $user, (string) $request->attributes->get('uwh.group_id'));

        return response()->json(['status' => SignInOutcome::SIGNED_IN, 'user' => AccountPresenter::user($user)]);
    }

    private static function assertOn(Request $request): void
    {
        if (! FeatureFlags::activeForGroup(FeatureFlags::PASSKEYS, (string) $request->attributes->get('uwh.group_id'))) {
            throw new ProblemException(404, 'feature-off', 'Not available yet', 'Passkeys aren’t available in this workspace yet.');
        }
    }

    private static function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new \LogicException('Signed in person expected.');
    }
}
