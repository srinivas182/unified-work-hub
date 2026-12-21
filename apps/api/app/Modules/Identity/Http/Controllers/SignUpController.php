<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Requests\ConfirmSignUpInput;
use App\Modules\Identity\Http\Requests\SignUpInput;
use App\Modules\Identity\Services\MobileTokenService;
use App\Modules\Identity\Services\SignUpService;
use App\Modules\Identity\Services\WebUrl;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;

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
}
