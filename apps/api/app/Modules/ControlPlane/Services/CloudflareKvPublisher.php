<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use Illuminate\Support\Facades\Http;

/**
 * Writes routes to the Workers KV namespace the edge Worker reads
 * (apps/edge). Keys are web addresses; values are {"cell", "group"}.
 */
final readonly class CloudflareKvPublisher implements EdgeRoutePublisher
{
    public function __construct(
        private string $accountId,
        private string $namespaceId,
        private string $apiToken,
    ) {}

    public function put(string $host, array $route): void
    {
        Http::withToken($this->apiToken)
            ->withBody(json_encode($route, JSON_THROW_ON_ERROR), 'application/json')
            ->put($this->url($host))
            ->throw();
    }

    public function delete(string $host): void
    {
        Http::withToken($this->apiToken)->delete($this->url($host))->throw();
    }

    private function url(string $host): string
    {
        return sprintf(
            'https://api.cloudflare.com/client/v4/accounts/%s/storage/kv/namespaces/%s/values/%s',
            rawurlencode($this->accountId),
            rawurlencode($this->namespaceId),
            rawurlencode($host),
        );
    }
}
