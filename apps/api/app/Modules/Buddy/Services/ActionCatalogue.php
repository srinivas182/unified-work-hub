<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Services;

use App\Modules\Organisation\Contracts\Entitlements;
use App\Support\Modules\ModuleSwitches;
use Illuminate\Support\Facades\Gate;

/**
 * The actions this person may ask the assistant to take (Sprint 47B,
 * ADR-0136): every module's published actions, minus modules not in the
 * package or switched off for the company, minus anything their role doesn't
 * allow. The assistant only ever sees this list.
 */
final class ActionCatalogue
{
    /** @var list<array{key: string, module: string, label: string, permission: string|null, method: string, path: string, params: array<string, array<string, mixed>>}>|null */
    private ?array $all = null;

    public function __construct(private readonly Entitlements $entitlements, private readonly ModuleSwitches $switches) {}

    /** @return list<array{key: string, module: string, label: string, permission: string|null, method: string, path: string, params: array<string, array<string, mixed>>}> */
    public function all(): array
    {
        if ($this->all === null) {
            $data = json_decode((string) @file_get_contents(resource_path('openapi/buddy-actions.json')), true);
            /** @var list<array{key: string, module: string, label: string, permission: string|null, method: string, path: string, params: array<string, array<string, mixed>>}> $list */
            $list = is_array($data) && is_array($data['actions'] ?? null) ? $data['actions'] : [];
            $this->all = $list;
        }

        return $this->all;
    }

    /** @return list<array{key: string, module: string, label: string, permission: string|null, method: string, path: string, params: array<string, array<string, mixed>>}> */
    public function forPerson(?string $companyId): array
    {
        return array_values(array_filter($this->all(), function (array $a) use ($companyId): bool {
            if (! $this->entitlements->allows($a['module'])) {
                return false;
            }
            if ($companyId !== null && ! $this->switches->isOn($a['module'], $companyId)) {
                return false;
            }

            return $a['permission'] === null || Gate::allows($a['permission'], $companyId);
        }));
    }

    /** @return array{key: string, module: string, label: string, permission: string|null, method: string, path: string, params: array<string, array<string, mixed>>}|null */
    public function find(string $key, ?string $companyId): ?array
    {
        foreach ($this->forPerson($companyId) as $a) {
            if ($a['key'] === $key) {
                return $a;
            }
        }

        return null;
    }

    /** One line per action for the model: key, what it does, and its inputs. */
    public function describe(?string $companyId): string
    {
        return implode("\n", array_map(function (array $a): string {
            $inputs = array_map(fn (string $n, array $p): string => $n.($p['required'] ?? false ? '*' : '').':'.($p['type'] ?? 'string').(isset($p['enum']) ? '('.implode('|', array_map('strval', (array) $p['enum'])).')' : '').(isset($p['format']) ? '['.$p['format'].']' : '').(isset($p['items']) ? '[{'.$p['items'].'}]' : ''), array_keys($a['params']), $a['params']);

            return "- {$a['key']} [".($a['method'] === 'GET' ? 'look' : 'change')."] {$a['label']}".($inputs === [] ? '' : ' | '.implode(', ', $inputs));
        }, $this->forPerson($companyId)));
    }
}
