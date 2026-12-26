<?php

declare(strict_types=1);

namespace App\Modules\Routing\Setup;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Routing\Models\RoutingRule;
use App\Modules\Routing\Permissions;
use App\Support\Setup\SetupRefs;
use App\Support\Setup\SetupSection;

/**
 * Copying routing rules (Sprint 48A, ADR-0139). They arrive switched off, without
 * inboxes (each workspace connects its own), for the owner to check and switch on.
 */
final readonly class RoutingSetupSection implements SetupSection
{
    public function __construct(private AuditTrail $audit) {}

    public function key(): string
    {
        return 'routing';
    }

    public function label(): string
    {
        return 'Routing rules (arrive switched off)';
    }

    public function export(array $refs): array
    {
        $items = [];
        foreach (RoutingRule::query()->orderBy('position')->get() as $r) {
            $targets = array_values(array_filter($r->targets, fn (array $t): bool => isset($refs[$t['company_id'] ?? ''])));
            if ($targets === []) {
                continue;
            }
            $items[] = SetupRefs::out(['company' => SetupRefs::GROUP, 'name' => $r->name, 'position' => $r->position, 'channels' => $r->channels, 'words' => $r->words,
                'targets' => array_map(fn (array $t): array => ['company' => $t['company_id'], 'assign' => $t['assign']], $targets), 'pick' => $r->pick], $refs);
        }

        return $items;
    }

    public function describe(array $items): array
    {
        return array_map(function (array $i): string {
            $n = count((array) ($i['targets'] ?? []));

            return '“'.SetupRefs::text($i, 'name', 80, '?').'”: '.count((array) ($i['words'] ?? [])).' words, to '.$n.($n === 1 ? ' company' : ' companies');
        }, $items);
    }

    public function import(array $items): array
    {
        $added = $skipped = 0;
        foreach ($items as $i) {
            $name = SetupRefs::text($i, 'name', 80);
            $targets = [];
            foreach ((array) ($i['targets'] ?? []) as $t) {
                if (is_array($t) && is_string($t['company'] ?? null) && preg_match('/^[0-9a-f-]{36}$/i', $t['company']) === 1) {
                    $assign = (array) ($t['assign'] ?? []);
                    $targets[] = ['company_id' => $t['company'], 'assign' => ['strategy' => in_array($assign['strategy'] ?? null, Permissions::STRATEGIES, true) ? $assign['strategy'] : 'none',
                        'role' => SetupRefs::text($assign, 'role', 40), 'skill' => SetupRefs::text($assign, 'skill', 40)]];
                }
            }
            if ($name === null || $targets === [] || RoutingRule::query()->where('name', $name)->exists()) {
                $skipped++;

                continue;
            }
            $words = array_values(array_filter((array) ($i['words'] ?? []), fn (mixed $w): bool => is_string($w) && mb_strlen($w) <= 60));
            $channels = array_values(array_intersect((array) ($i['channels'] ?? []), Permissions::CHANNELS));
            $rule = RoutingRule::create(['name' => $name, 'position' => (int) RoutingRule::query()->max('position') + 1, 'active' => false, 'channels' => $channels, 'mailbox_ids' => [],
                'words' => array_slice($words, 0, 50), 'targets' => $targets, 'pick' => in_array($i['pick'] ?? null, Permissions::PICKS, true) ? $i['pick'] : 'all']);
            $this->audit->record('routing.rule.saved', 'routing_rule', $rule->id, changes: ['after' => ['name' => $name, 'copied' => true]]);
            $added++;
        }

        return ['added' => $added, 'skipped' => $skipped, 'notes' => []];
    }
}
