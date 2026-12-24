<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\Cells;
use App\Modules\ControlPlane\Models\Cell;

/** Sends one signed PUT to every cell still serving customers (ADR-0015). */
final readonly class CellBroadcast implements Cells
{
    public function __construct(private CellClient $client) {}

    public function putToAll(string $path, array $body): array
    {
        $reached = 0;
        $failed = [];
        foreach (Cell::query()->whereIn('status', ['active', 'draining'])->orderBy('key')->get() as $cell) {
            try {
                $this->client->put($cell, $path, $body);
                $reached++;
            } catch (\Throwable) {
                $failed[] = $cell->key;
            }
        }

        return ['reached' => $reached, 'failed' => $failed];
    }

    public function serving(): array
    {
        return array_values(Cell::query()->whereIn('status', ['active', 'draining'])->orderBy('key')->get()
            ->map(fn (Cell $c): array => ['key' => $c->key, 'region' => $c->region, 'origin_url' => $c->origin_url])->all());
    }
}
