<?php

declare(strict_types=1);

namespace App\Modules\Setup\Services;

use App\Modules\Workflows\Contracts\WorkflowStarters;
use App\Support\Http\ControlPlaneClient;
use App\Support\Packs\PackShape;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The industry packs a company can start from: the built-in ones, replaced
 * by newer versions HQ published in the template studio when the control
 * plane is reachable. A pack HQ published that doesn't fit the shape is skipped.
 */
final readonly class PackCatalogue
{
    public function __construct(private ControlPlaneClient $controlPlane, private Cache $cache, private WorkflowStarters $starters) {}

    /** @return array<string, array<mixed>> key => pack */
    public function all(): array
    {
        $packs = [];
        foreach ((array) config('uwh.industry_packs') as $key => $pack) {
            if (is_string($key) && is_array($pack)) {
                $packs[$key] = $pack;
            }
        }

        return array_merge($packs, $this->published());
    }

    /** @return array<mixed>|null */
    public function find(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array<string, array<mixed>> */
    private function published(): array
    {
        if ((string) config('uwh.control_plane.url') === '') {
            return [];
        }

        return $this->cache->remember('setup.published-packs', 600, function (): array {
            try {
                $response = $this->controlPlane->get('templates/industry-packs');
            } catch (\Throwable) {
                return [];
            }
            if (! $response->successful()) {
                return [];
            }
            $keys = array_column($this->starters->starters(), 'key');
            $out = [];
            foreach ((array) $response->json('data', []) as $row) {
                if (is_array($row) && is_string($row['key'] ?? null) && is_array($row['content'] ?? null) && PackShape::problems($row['content'], $keys) === []) {
                    $out[$row['key']] = $row['content'];
                }
            }

            return $out;
        });
    }
}
