<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\RefreshToken;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Mobile sign-in tokens (ADR-0014): 15-minute access tokens bound to one
 * group, renewed with single-use refresh tokens. Reusing a refresh token
 * revokes its whole chain, because that means it was stolen.
 */
final class MobileTokenService
{
    public const ABILITY_SETUP_ONLY = 'two-factor-setup-only';

    /**
     * @param  list<string>  $extraAbilities
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     */
    public function issue(User $user, string $groupId, string $deviceName, array $extraAbilities = [], ?string $familyId = null): array
    {
        return DB::transaction(function () use ($user, $groupId, $deviceName, $extraAbilities, $familyId): array {
            $minutes = (int) config('uwh.identity.mobile_access_minutes', 15);
            $access = $user->createToken($deviceName, [self::groupAbility($groupId), ...$extraAbilities], now()->addMinutes($minutes));

            $refresh = SecretToken::generate();
            RefreshToken::create([
                'user_id' => $user->id,
                'group_id' => $groupId,
                'family_id' => $familyId ?? (string) Str::uuid7(),
                'token_hash' => SecretToken::hash($refresh),
                'access_token_id' => $access->accessToken->getKey(),
                'device_name' => $deviceName,
                'expires_at' => now()->addDays((int) config('uwh.identity.mobile_refresh_days', 30)),
            ]);

            if ($familyId === null) {
                app(AuditTrail::class)->record('identity.sign_in.succeeded', 'person', $user->id,
                    changes: ['via' => 'mobile', 'device' => $deviceName], actorId: $user->id, actorName: $user->name);
            }

            return ['access_token' => $access->plainTextToken, 'refresh_token' => $refresh, 'expires_in' => $minutes * 60];
        });
    }

    /**
     * Swaps a refresh token for a new pair. Returns null if it is unknown,
     * expired, for another group, or already used (which revokes the chain).
     *
     * @return array{access_token: string, refresh_token: string, expires_in: int}|null
     */
    public function refresh(string $refreshToken, string $groupId): ?array
    {
        return DB::transaction(function () use ($refreshToken, $groupId): ?array {
            $token = RefreshToken::query()->where('token_hash', SecretToken::hash($refreshToken))->lockForUpdate()->first();

            if ($token === null || $token->group_id !== $groupId) {
                return null;
            }

            if ($token->used_at !== null || $token->revoked_at !== null) {
                $this->revokeFamily($token->family_id);

                return null;
            }

            if ($token->expires_at->isPast()) {
                return null;
            }

            $token->forceFill(['used_at' => now()])->save();
            if ($token->access_token_id !== null) {
                PersonalAccessToken::query()->whereKey($token->access_token_id)->delete();
            }

            $user = User::query()->find($token->user_id);
            if ($user === null) {
                return null;
            }

            return $this->issue($user, $groupId, $token->device_name, [], $token->family_id);
        });
    }

    /** Signs a phone out: its access token and its whole refresh chain. */
    public function revokeForAccessToken(PersonalAccessToken $accessToken): void
    {
        $familyId = RefreshToken::query()->where('access_token_id', $accessToken->getKey())->value('family_id');
        if (is_string($familyId)) {
            $this->revokeFamily($familyId);
        }
        $accessToken->delete();
    }

    public function revokeFamily(string $familyId): void
    {
        $accessIds = RefreshToken::query()->where('family_id', $familyId)->whereNotNull('access_token_id')->pluck('access_token_id');
        PersonalAccessToken::query()->whereIn('id', $accessIds)->delete();
        RefreshToken::query()->where('family_id', $familyId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function revokeAllForUser(string $userId): void
    {
        RefreshToken::query()->where('user_id', $userId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        PersonalAccessToken::query()->where('tokenable_type', User::class)->where('tokenable_id', $userId)->delete();
    }

    /** Signs someone out of their phones and tokens for one workspace only (a leaver), leaving other workspaces alone. */
    public function revokeForGroup(string $userId, string $groupId): void
    {
        $ids = PersonalAccessToken::query()->where('tokenable_type', User::class)->where('tokenable_id', $userId)
            ->where('abilities', 'like', '%'.json_encode(self::groupAbility($groupId)).'%')->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        $families = RefreshToken::query()->whereIn('access_token_id', $ids)->pluck('family_id');
        RefreshToken::query()->whereIn('family_id', $families)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        PersonalAccessToken::query()->whereIn('id', $ids)->delete();
    }

    public static function groupAbility(string $groupId): string
    {
        return 'group:'.$groupId;
    }
}
