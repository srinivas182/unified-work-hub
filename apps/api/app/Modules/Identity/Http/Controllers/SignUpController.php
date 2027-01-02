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
     * @response 202 array{status: 'check_email', test_link?: string}
     */
    public function store(SignUpInput $request, SignUpService $signUps): JsonResponse
    {
        $testLink = $signUps->request(
            $request->string('name')->trim()->value(),
            $request->string('email')->value(),
            $request->string('password')->value(),
            $request->string('company_name')->trim()->value(),
            $request->filled('description') ? $request->string('description')->value() : null,
            $request->filled('phone') ? $request->string('phone')->value() : null,
            $request->filled('ref') ? $request->string('ref')->value() : null,
        );

        // Test servers only, for made-up addresses (ADR-0166); real sign-ups never see it.
        return response()->json(['status' => 'check_email'] + ($testLink !== null ? ['test_link' => $testLink] : []), 202);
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
     * @response array{data: array{trial: array{on: bool, days: int}, ways: list<string>, packages: list<array{key: string, name: string, description: string|null, price_per_seat: int, min_seats: int, modules: list<string>, trial_days: int}>, whatsapp: array{number: string, hours: string}|null}}
     */
    public function options(SocialSignIn $social): JsonResponse
    {
        $on = config('uwh.sign_up.trial') === 'on';
        $packages = json_decode((string) config('uwh.website.packages', '[]'), true);

        return response()->json(['data' => [
            'trial' => ['on' => $on, 'days' => $on ? max(1, (int) config('uwh.sign_up.trial_days')) : 0],
            'ways' => ['email', ...$social->signUpProviders()],
            // For the website's prices (Sprint 30A).
            'packages' => is_array($packages) ? array_values(array_filter($packages, 'is_array')) : [],
            // Our own WhatsApp for questions before signing up (Sprint 30B).
            'whatsapp' => self::whatsapp('sales'),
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
            'ref' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Za-z0-9-]{4,16}$/'],
        ]);
        $description = isset($data['description']) && is_string($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null;

        return response()->json(['data' => ['url' => $social->startSignUp($provider, trim((string) $data['company_name']), $description, isset($data['ref']) ? (string) $data['ref'] : null)]]);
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

    /**
     * "Build my hub" from the website (Sprint 30A): a working hub from a few
     * sentences, no email needed until they want to keep it.
     *
     * @unauthenticated
     *
     * @status 201
     *
     * @response array{workspace_url: string, handoff_code: string}
     */
    public function demo(Request $request, SignUpService $signUps): JsonResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'min:10', 'max:600'],
            'company_name' => ['nullable', 'string', 'max:120'],
            // Left empty by people; bots fill it in.
            'website' => ['present', 'max:0'],
        ]);
        $name = isset($data['company_name']) && is_string($data['company_name']) && trim($data['company_name']) !== '' ? trim($data['company_name']) : 'My business';
        $result = $signUps->createDemo($name, (string) $data['description']);

        return response()->json(['workspace_url' => WebUrl::to($result->group->primaryHost, '/'), 'handoff_code' => $result->handoffCode], 201);
    }

    /**
     * Our WhatsApp number for sales or support, from HQ (Sprint 30B).
     *
     * @return array{number: string, hours: string}|null
     */
    public static function whatsapp(string $which): ?array
    {
        $number = (string) config($which === 'sales' ? 'uwh.website.whatsapp_sales' : 'uwh.website.whatsapp_support');
        if ($number === '' && $which === 'sales') {
            $number = (string) config('uwh.website.whatsapp_support');
        }

        return preg_match('/^\+\d{10,15}$/', $number) === 1 ? ['number' => $number, 'hours' => (string) config('uwh.website.support_hours')] : null;
    }
}
