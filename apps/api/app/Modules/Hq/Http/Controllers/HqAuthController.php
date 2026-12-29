<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqSignIn;
use App\Support\Security\TestTwoFactorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final readonly class HqAuthController
{
    public function __construct(private HqSignIn $signIn) {}

    /**
     * HQ sign-in.
     *
     * Email, password and the authenticator code (once two-step is set up).
     *
     * @unauthenticated
     *
     * @response array{data: array<string, mixed>, two_factor_setup_required: bool}
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:10'],
        ]);
        $staff = $this->signIn->attempt($request, (string) $data['email'], (string) $data['password'], isset($data['code']) ? (string) $data['code'] : null);

        return response()->json(['data' => self::present($staff), 'two_factor_setup_required' => ! $staff->hasTwoFactor() && ! TestTwoFactorCode::active()]);
    }

    /** The signed-in HQ staff member and what their role allows. */
    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => self::present(self::staff($request)), 'two_factor_setup_required' => ! self::staff($request)->hasTwoFactor() && ! TestTwoFactorCode::active()]);
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::guard('hq')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['status' => 'signed_out']);
    }

    /**
     * Start two-step set-up.
     *
     * @response array{data: array{secret: string, otpauth_url: string}}
     */
    public function beginTwoFactor(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->signIn->beginTwoFactor(self::staff($request))]);
    }

    public function confirmTwoFactor(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'digits:6']]);
        $this->signIn->confirmTwoFactor($request, self::staff($request), $request->string('code')->value());

        return response()->json(['status' => 'two_factor_on']);
    }

    /** @return array<string, mixed> */
    private static function present(HqStaff $staff): array
    {
        return ['id' => $staff->id, 'name' => $staff->name, 'email' => $staff->email, 'role' => $staff->role, 'abilities' => HqAccess::abilities($staff)];
    }

    private static function staff(Request $request): HqStaff
    {
        /** @var HqStaff $staff */
        $staff = Auth::guard('hq')->user();

        return $staff;
    }
}
