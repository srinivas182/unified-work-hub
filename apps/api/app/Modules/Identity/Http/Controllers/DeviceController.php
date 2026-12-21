<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Http\Requests\PasswordConfirmationInput;
use App\Modules\Identity\Models\KnownDevice;
use App\Modules\Identity\Models\RefreshToken;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\MobileTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** "Your devices": where you're signed in, and signing them out. */
final readonly class DeviceController
{
    public function __construct(private MobileTokenService $tokens) {}

    /**
     * Your devices.
     *
     * Browsers and phones you've signed in from, and phones that are signed in now.
     */
    public function index(Request $request): JsonResponse
    {
        $user = self::user($request);

        $phones = RefreshToken::query()
            ->where('user_id', $user->id)->whereNull('revoked_at')->whereNull('used_at')->where('expires_at', '>', now())
            ->orderByDesc('created_at')->get()
            ->map(fn (RefreshToken $t): array => ['id' => $t->family_id, 'name' => $t->device_name, 'last_active_at' => $t->created_at?->toIso8601String()])
            ->values()->all();

        $devices = KnownDevice::query()->where('user_id', $user->id)->orderByDesc('last_seen_at')->get()
            ->map(fn (KnownDevice $d): array => ['id' => $d->id, 'label' => $d->label, 'last_seen_at' => $d->last_seen_at->toIso8601String()])
            ->values()->all();

        return response()->json(['data' => ['signed_in_phones' => $phones, 'known_devices' => $devices]]);
    }

    /** Sign out a phone. */
    public function destroyPhone(Request $request, string $familyId): JsonResponse
    {
        $user = self::user($request);
        $exists = RefreshToken::query()->where('user_id', $user->id)->where('family_id', $familyId)->exists();
        if (! $exists) {
            throw new NotFoundHttpException;
        }

        $this->tokens->revokeFamily($familyId);

        return response()->json(['status' => 'signed_out']);
    }

    /**
     * Sign out everywhere else.
     *
     * Every other browser and phone is signed out. Needs your password.
     */
    public function signOutOthers(PasswordConfirmationInput $request): JsonResponse
    {
        $user = self::user($request);

        $password = $request->string('password')->value();
        $current = $user->currentAccessToken();
        $keepFamily = null;

        // Re-hashing the password ends every other browser session (their stored
        // hash no longer matches). On the web, the current session keeps working.
        if ($current instanceof PersonalAccessToken) {
            $user->forceFill(['password' => $password])->save();
            $keepFamily = RefreshToken::query()->where('access_token_id', $current->getKey())->value('family_id');
        } else {
            Auth::guard('web')->logoutOtherDevices($password);
        }

        RefreshToken::query()->where('user_id', $user->id)->whereNull('revoked_at')
            ->when(is_string($keepFamily), fn ($q) => $q->where('family_id', '!=', $keepFamily))
            ->pluck('family_id')->unique()
            ->each(fn (string $family) => $this->tokens->revokeFamily($family));
        app(AuditTrail::class)->record('identity.devices.signed_out', 'person', $user->id);

        return response()->json(['status' => 'signed_out_elsewhere']);
    }

    private static function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
