<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services;

use App\Modules\Integrations\Contracts\IntegrationConnections;
use App\Modules\Integrations\Models\Connection;
use Illuminate\Database\Eloquent\Builder;

/**
 * Looks up working connections for other modules (no permission check: the
 * caller acts for the company; row-level security keeps it in the group).
 * A company's own connection wins over the group's.
 */
final readonly class ConnectionDirectory implements IntegrationConnections
{
    public function for(?string $companyId, string $provider): ?array
    {
        $connection = $this->find($companyId, fn ($q) => $q->where('provider', $provider));

        return $connection === null ? null : self::present($connection);
    }

    public function connectedIn(?string $companyId, string $category): array
    {
        $providers = Connection::query()
            ->where('category', $category)->where('status', Connection::STATUS_CONNECTED)
            ->where(fn ($q) => $q->whereNull('company_id')->when($companyId !== null, fn ($q) => $q->orWhere('company_id', $companyId)))
            ->orderBy('provider')->get()
            ->map(fn (Connection $c): string => $c->provider)->all();

        return array_values(array_unique($providers));
    }

    /** The company's (or else the group's) working connection in a category. */
    public function firstIn(?string $companyId, string $category): ?Connection
    {
        return $this->find($companyId, fn ($q) => $q->where('category', $category));
    }

    /**
     * @return array{id: string, provider: string, mode: string, credentials: array<string, string>, settings: array<string, mixed>}
     */
    public static function present(Connection $connection): array
    {
        return [
            'id' => $connection->id,
            'provider' => $connection->provider,
            'mode' => $connection->mode,
            'credentials' => $connection->credentials,
            'settings' => $connection->settings,
        ];
    }

    /** @param callable(Builder<Connection>): mixed $where */
    private function find(?string $companyId, callable $where): ?Connection
    {
        $rows = Connection::query()->where('status', Connection::STATUS_CONNECTED)->where(fn ($q) => $where($q))
            ->where(fn ($q) => $q->whereNull('company_id')->when($companyId !== null, fn ($q) => $q->orWhere('company_id', $companyId)))
            ->get();

        return $rows->firstWhere('company_id', $companyId) ?? $rows->firstWhere('company_id', null);
    }
}
