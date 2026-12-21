<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\CustomHostnameProvider;
use Illuminate\Support\Str;

/**
 * Development stand-in for Cloudflare: a new domain is pending, and becomes
 * active the first time it is checked. Never bound in production.
 */
final class LocalCustomHostnames implements CustomHostnameProvider
{
    public function create(string $host): array
    {
        return [
            'provider_id' => 'local-'.Str::lower(Str::random(12)),
            'status' => 'pending',
            'records' => [['type' => 'TXT', 'name' => '_cf-custom-hostname.'.$host, 'value' => (string) Str::uuid(), 'purpose' => 'ownership']],
            'failure_reason' => null,
        ];
    }

    public function status(string $providerId): array
    {
        return ['provider_id' => $providerId, 'status' => 'active', 'records' => [], 'failure_reason' => null];
    }

    public function delete(string $providerId): void {}
}
