<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqPasskeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** HQ passkeys: add, list, remove, and sign in with one (Sprint 54A-2, ADR-0151). */
final readonly class HqPasskeyController
{
    public function __construct(private HqPasskeys $passkeys) {}

    /**
     * Your HQ passkeys.
     *
     * @response array{data: list<array{id: string, name: string, created_at: string, last_used_at: string|null}>}
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->passkeys->list(self::staff())]);
    }

    /** Start adding a passkey; needs your password. */
    public function options(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:200']]);

        return response()->json(['data' => $this->passkeys->registrationOptions(self::staff(), (string) $data['password'])]);
    }

    /** Save a passkey after your device has made it. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'credential' => ['required', 'array']]);
        /** @var array<string, mixed> $credential */
        $credential = $data['credential'];
        $passkey = $this->passkeys->register(self::staff(), $credential, trim((string) $data['name']));

        return response()->json(['data' => ['id' => $passkey->id, 'name' => $passkey->name]], 201);
    }

    public function destroy(string $passkey): JsonResponse
    {
        $this->passkeys->remove(self::staff(), $passkey);

        return response()->json(['status' => 'removed']);
    }

    /**
     * Start signing in to HQ with a passkey.
     *
     * @unauthenticated
     *
     * @response array{data: array{ticket: string, options: array<string, mixed>}}
     */
    public function signInOptions(): JsonResponse
    {
        return response()->json(['data' => $this->passkeys->signInOptions()]);
    }

    /**
     * Sign in to HQ with a passkey.
     *
     * @unauthenticated
     */
    public function signIn(Request $request): JsonResponse
    {
        $data = $request->validate(['ticket' => ['required', 'string', 'max:64'], 'credential' => ['required', 'array']]);
        /** @var array<string, mixed> $credential */
        $credential = $data['credential'];
        $staff = $this->passkeys->signIn($request, (string) $data['ticket'], $credential);

        return response()->json(['data' => ['id' => $staff->id, 'name' => $staff->name, 'email' => $staff->email, 'role' => $staff->role,
            'abilities' => HqAccess::abilities($staff)], 'two_factor_setup_required' => false]);
    }

    private static function staff(): HqStaff
    {
        /** @var HqStaff $staff */
        $staff = Auth::guard('hq')->user();

        return $staff;
    }
}
