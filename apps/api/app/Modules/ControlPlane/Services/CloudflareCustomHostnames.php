<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\CustomHostnameProvider;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Cloudflare for SaaS custom hostnames. HTTPS certificates are validated over
 * HTTP once the customer's CNAME points at our fallback origin; ownership is
 * proven with Cloudflare's TXT record.
 */
final readonly class CloudflareCustomHostnames implements CustomHostnameProvider
{
    public function __construct(private string $zoneId, private string $apiToken) {}

    public function create(string $host): array
    {
        $result = $this->api()->post($this->url(), [
            'hostname' => $host,
            'ssl' => ['method' => 'http', 'type' => 'dv', 'settings' => ['min_tls_version' => '1.2']],
        ])->throw()->json('result');

        return self::state(is_array($result) ? $result : []);
    }

    public function status(string $providerId): array
    {
        $result = $this->api()->get($this->url($providerId))->throw()->json('result');

        return self::state(is_array($result) ? $result : []);
    }

    public function delete(string $providerId): void
    {
        $response = $this->api()->delete($this->url($providerId));
        if ($response->status() !== 404) {
            $response->throw();
        }
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array{provider_id: string|null, status: string, records: list<array{type: string, name: string, value: string, purpose: string}>, failure_reason: string|null}
     */
    private static function state(array $result): array
    {
        $records = [];
        $ownership = $result['ownership_verification'] ?? null;
        if (is_array($ownership) && is_string($ownership['name'] ?? null) && is_string($ownership['value'] ?? null)) {
            $records[] = ['type' => 'TXT', 'name' => $ownership['name'], 'value' => $ownership['value'], 'purpose' => 'ownership'];
        }

        $ssl = is_array($result['ssl'] ?? null) ? $result['ssl'] : [];
        $hostnameStatus = (string) ($result['status'] ?? 'pending');
        $sslStatus = (string) ($ssl['status'] ?? 'pending');
        $errors = array_merge((array) ($result['verification_errors'] ?? []), array_column((array) ($ssl['validation_errors'] ?? []), 'message'));

        $status = match (true) {
            $hostnameStatus === 'active' && $sslStatus === 'active' => 'active',
            in_array($hostnameStatus, ['blocked', 'moved', 'deleted'], true) => 'failed',
            default => 'pending',
        };

        return [
            'provider_id' => is_string($result['id'] ?? null) ? $result['id'] : null,
            'status' => $status,
            'records' => $records,
            'failure_reason' => $errors === [] ? null : mb_substr(implode(' ', array_map(strval(...), $errors)), 0, 250),
        ];
    }

    private function api(): PendingRequest
    {
        return Http::withToken($this->apiToken)->acceptJson()->timeout(15);
    }

    private function url(?string $id = null): string
    {
        $base = 'https://api.cloudflare.com/client/v4/zones/'.rawurlencode($this->zoneId).'/custom_hostnames';

        return $id === null ? $base : $base.'/'.rawurlencode($id);
    }
}
