<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Permissions;
use App\Modules\Identity\Services\SingleSignOn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/** Single sign-on with the company's own identity provider (Sprint 45C, ADR-0129). */
final readonly class SsoController
{
    public function __construct(private SingleSignOn $sso) {}

    /**
     * Whether company sign-in applies to an email (by its domain only).
     *
     * @unauthenticated
     */
    public function check(Request $request): JsonResponse
    {
        $d = $request->validate(['email' => ['required', 'string', 'max:254']]);

        return response()->json(['data' => $this->sso->check(mb_strtolower((string) $d['email']))]);
    }

    /**
     * Start signing in with the company's identity provider.
     *
     * @unauthenticated
     */
    public function start(Request $request): JsonResponse
    {
        $d = $request->validate(['email' => ['nullable', 'email', 'max:254'], 'client' => ['nullable', Rule::in(['web', 'phone'])]]);

        return response()->json(['data' => ['url' => $this->sso->start($request->getHost(), (string) ($d['client'] ?? 'web'), isset($d['email']) ? (string) $d['email'] : null)]]);
    }

    /** @unauthenticated */
    public function callback(Request $request): RedirectResponse
    {
        $code = $request->query('code');
        $error = $request->query('error');

        return redirect()->away($this->sso->finish($request->getHost(), (string) $request->query('state', ''), is_string($code) ? $code : null, is_string($error) ? $error : null));
    }

    public function show(Request $request): JsonResponse
    {
        Gate::authorize(Permissions::POLICY_UPDATE);

        return response()->json(['data' => $this->sso->present($request->getHost())]);
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize(Permissions::POLICY_UPDATE);
        /** @var array{kind: string, label?: string|null, tenant?: string|null, issuer?: string|null, client_id: string, client_secret?: string|null, domains: list<string>, enabled?: bool, required?: bool, trust_two_step?: bool, join_role?: string|null, join_company_id?: string|null} $d */
        $d = $request->validate([
            'kind' => ['required', Rule::in(SingleSignOn::KINDS)], 'label' => ['nullable', 'string', 'max:60'], 'tenant' => ['nullable', 'string', 'max:100'],
            'issuer' => ['nullable', 'string', 'max:300'], 'client_id' => ['required', 'string', 'max:200'], 'client_secret' => ['nullable', 'string', 'max:500'],
            'domains' => ['required', 'array', 'min:1', 'max:10'], 'domains.*' => ['string', 'max:253'], 'enabled' => ['sometimes', 'boolean'], 'required' => ['sometimes', 'boolean'],
            'trust_two_step' => ['sometimes', 'boolean'], 'join_role' => ['nullable', 'string', 'max:40'], 'join_company_id' => ['nullable', 'uuid'],
        ]);

        return response()->json(['data' => $this->sso->save($d, $request->getHost())]);
    }

    /** The owner tries company sign-in before switching it on. */
    public function test(Request $request): JsonResponse
    {
        Gate::authorize(Permissions::POLICY_UPDATE);
        $key = 'sso-test:'.$request->user()?->getAuthIdentifier();
        abort_if(RateLimiter::tooManyAttempts($key, 10), 429);
        RateLimiter::hit($key, 600);

        return response()->json(['data' => ['url' => $this->sso->start($request->getHost(), 'web', null, true)]]);
    }

    public function destroy(): Response
    {
        Gate::authorize(Permissions::POLICY_UPDATE);
        $this->sso->remove();

        return response()->noContent();
    }
}
