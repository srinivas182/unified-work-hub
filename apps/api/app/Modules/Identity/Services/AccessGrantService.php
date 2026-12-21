<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Contracts\AccessGrants;
use App\Modules\Identity\Models\AccessGrant;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Carbon;

final readonly class AccessGrantService implements AccessGrants
{
    public function __construct(private AuthFactory $auth) {}

    public function grant(string $userId, string $companyId, string $resourceType, string $resourceId, ?Carbon $expiresAt = null): void
    {
        $by = $this->auth->guard()->id();

        AccessGrant::query()->updateOrCreate(
            ['user_id' => $userId, 'resource_type' => $resourceType, 'resource_id' => $resourceId],
            ['company_id' => $companyId, 'granted_by' => $by !== null ? (string) $by : null, 'expires_at' => $expiresAt],
        );
    }

    public function revoke(string $userId, string $resourceType, string $resourceId): void
    {
        AccessGrant::query()->where('user_id', $userId)->where('resource_type', $resourceType)->where('resource_id', $resourceId)->delete();
    }

    public function holders(string $resourceType, string $resourceId): array
    {
        return array_values(array_map(strval(...), AccessGrant::query()->active()
            ->where('resource_type', $resourceType)->where('resource_id', $resourceId)->pluck('user_id')->all()));
    }
}
