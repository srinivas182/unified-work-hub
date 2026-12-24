<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Requests\ConfirmSignUpInput;
use App\Modules\Identity\Http\Requests\SignUpInput;
use App\Modules\Identity\Services\MobileTokenService;
use App\Modules\Identity\Services\SignUpService;
use App\Modules\Identity\Services\SocialSignIn;
use App\Modules\Identity\Services\WebUrl;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Sign-up on the shared address. */
final class SignUpController
{
    /**
     * Start sign-up.
     *
     * Always answers the same way, whether or not the email address already
     * has an account. We email a confirmation link and a 6-digit code.
     *
     * @unauthenticated
     *
     * @response 202 array{status: 'check_email'}
     */
    public function store(SignUpInput $request, SignUpService $signUps): JsonResponse
    {
        $signUps->request(
            $request->string('name')->trim()->value(),
            $request->string('email')->value(),
            $request->string('password')->value(),
            $request->string('company_name')->trim()->value(),
            $request->filled('description') ? $request->string('description')->value() : null,
            $request->filled('phone') ? $request->string('phone')->value() : null,
        );

        return response()->json(['status' => 'check_email'], 202);
    }

    /**
     * Confirm sign-up.
     *
     * Creates the workspace. Web gets a single-use handoff code to sign in on
     * the new web address; mobile gets tokens straight away.
     *
     * @unauthenticated
     */
    public function confirm(ConfirmSignUpInput $request, SignUpService $signUps, MobileTokenService $tokens): JsonResponse
    {
        $result = $request->filled('token')
            ? $signUps->confirmWithToken($request->string('token')->value())
            : $signUps->confirmWithCode($request->string('email')->value(), $request->string('code')->value());

        if ($result === null) {
            throw new ProblemException(422, 'sign-up-confirmation-failed', 'That didn’t work',
                'The link or code is wrong, has expired, or was already used. Sign up again to get a new one.');
        }

        $body = [
            'workspace' => ['name' => $result->group->name, 'host' => $result->group->primaryHost],
            'workspace_url' => WebUrl::to($result->group->primaryHost, '/'),
        ];

        if ($request->input('client') === 'mobile') {
            $body['tokens'] = $tokens->issue($result->user, $result->group->id, $request->string('device_name')->value());
        } else {
            $body['handoff_code'] = $result->handoffCode;
        }

        return response()->json($body, 201);
    }

    /**
     * Ways to sign up, and the free trial.
     *
     * @unauthenticated
     *
     * @response array{data: array{trial: array{on: bool, days: int}, ways: list<string>}}
     */
    public function options(SocialSignIn $social): JsonResponse
    {
        $on = config('uwh.sign_up.trial') === 'on';

        return response()->json(['data' => [
            'trial' => ['on' => $on, 'days' => $on ? max(1, (int) config('uwh.sign_up.trial_days')) : 0],
            'ways' => ['email', ...$social->signUpProviders()],
        ]]);
    }

    /**
     * Sign up with Google or Microsoft.
     *
     * @unauthenticated
     *
     * @response array{data: array{url: string}}
     */
    public function socialStart(Request $request, SocialSignIn $social, string $provider): JsonResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:600'],
        ]);
        $description = isset($data['description']) && is_string($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null;

        return response()->json(['data' => ['url' => $social->startSignUp($provider, trim((string) $data['company_name']), $description)]]);
    }

    /**
     * Back from Google or Microsoft with a sign-up.
     *
     * @unauthenticated
     */
    public function socialCallback(Request $request, SocialSignIn $social, SignUpService $signUps): RedirectResponse
    {
        $code = $request->query('code');
        $error = $request->query('error');

        return redirect()->away($social->finishSignUp((string) $request->query('state', ''), is_string($code) ? $code : null, is_string($error) ? $error : null, $signUps));
    }
}
