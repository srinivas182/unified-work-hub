<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\SingleSignOn;
use App\Modules\Identity\Services\SocialSignIn;
use App\Support\Features\FeatureFlags;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Sign in with Google or Microsoft (ADR-0039). */
final readonly class SocialSignInController
{
    public function __construct(private SocialSignIn $social) {}

    /**
     * Ways to sign in here.
     *
     * Which buttons the sign-in page shows.
     *
     * @unauthenticated
     *
     * @response array{data: array{providers: list<string>, passkeys: bool}}
     */
    public function options(Request $request): JsonResponse
    {
        $groupId = (string) $request->attributes->get('uwh.group_id');

        return response()->json(['data' => [
            'providers' => $this->social->available($groupId),
            'passkeys' => FeatureFlags::activeForGroup(FeatureFlags::PASSKEYS, $groupId),
            'sso' => app(SingleSignOn::class)->buttonLabel(),
        ]]);
    }

    /**
     * Start signing in with Google or Microsoft.
     *
     * @unauthenticated
     *
     * @response array{data: array{url: string}}
     */
    public function start(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate(['client' => ['nullable', Rule::in(['web', 'phone'])]]);

        $client = ($data['client'] ?? null) === 'phone' ? 'phone' : 'web';

        return response()->json(['data' => ['url' => $this->social->start($provider, 'sign-in', $client, null)]]);
    }

    /**
     * Connect your Google or Microsoft account.
     *
     * @response array{data: array{url: string}}
     */
    public function connect(Request $request, string $provider): JsonResponse
    {
        return response()->json(['data' => ['url' => $this->social->start($provider, 'link', 'web', self::user($request)->id)]]);
    }

    /**
     * Your connected accounts.
     *
     * @response array{data: list<array{provider: string, email: string|null, connected_at: string, last_used_at: string|null}>}
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->social->connected(self::user($request))]);
    }

    public function destroy(Request $request, string $provider): JsonResponse
    {
        $this->social->disconnect(self::user($request), $provider);

        return response()->json(null, 204);
    }

    /**
     * Shared relay (app host).
     *
     * @unauthenticated
     */
    public function relay(Request $request): RedirectResponse|Response
    {
        $target = SocialSignIn::relayTarget((string) $request->query('state', ''), $request->query());

        return $target !== null ? redirect()->away($target) : response('This link is not valid. Go back and try signing in again.', 400);
    }

    /**
     * Back from Google or Microsoft (workspace).
     *
     * @unauthenticated
     */
    public function callback(Request $request): RedirectResponse
    {
        $code = $request->query('code');
        $error = $request->query('error');

        return redirect()->away($this->social->finish(
            $request->getHost(),
            (string) $request->query('state', ''),
            is_string($code) ? $code : null,
            is_string($error) ? $error : null,
        ));
    }

    private static function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new \LogicException('Signed in person expected.');
    }
}
