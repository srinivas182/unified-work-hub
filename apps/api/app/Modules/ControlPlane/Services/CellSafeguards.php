<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\Safeguards;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\CellSafeguard;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Support\Http\ProblemException;

/**
 * Hosting safeguards per cell (Sprint 48A, ADR-0139). ADR-0010 keeps real personal
 * information off a cell until these are in place: a cell outside South Africa also
 * needs a written basis for the cross-border transfer (POPIA s72) and customers told
 * where their information is kept.
 */
final readonly class CellSafeguards implements Safeguards
{
    /** @var array<string, array{label: string, why: string, abroad_only?: bool}> */
    public const ITEMS = [
        'operator_agreement' => ['label' => 'Operator agreement signed with the hosting provider', 'why' => 'POPIA section 21: a written contract that makes the provider keep the information safe and confidential.'],
        'encryption' => ['label' => 'Database, files and backups encrypted at rest', 'why' => 'POPIA section 19: reasonable technical measures against loss and unlawful access.'],
        'breach_plan' => ['label' => 'Breach notice plan ready, with names and numbers', 'why' => 'POPIA section 22: the Regulator and the people affected are told as soon as reasonably possible.'],
        'information_officer' => ['label' => 'Information officer registered with the Information Regulator', 'why' => 'POPIA section 55: someone answerable for how personal information is handled.'],
        'cross_border_basis' => ['label' => 'Basis for keeping information outside South Africa written down', 'why' => 'POPIA section 72: the country or the contract gives protection like POPIA\'s.', 'abroad_only' => true],
        'customer_told' => ['label' => 'Customers told in their agreement where their information is kept', 'why' => 'POPIA section 18: people know where their information goes.', 'abroad_only' => true],
    ];

    public function __construct(private CellClient $cells) {}

    public static function inCountry(string $region): bool
    {
        /** @var list<string> $regions */
        $regions = (array) config('uwh.cells.in_country_regions', []);

        return in_array($region, $regions, true);
    }

    /** @return list<string> the safeguards this cell needs */
    public static function required(Cell $cell): array
    {
        $inCountry = self::inCountry($cell->region);

        return array_keys(array_filter(self::ITEMS, fn (array $i): bool => ! ($i['abroad_only'] ?? false) || ! $inCountry));
    }

    public function checklist(string $cellId): array
    {
        $cell = $this->cell($cellId);
        $rows = CellSafeguard::query()->where('cell_id', $cell->id)->get()->keyBy('key');
        $items = [];
        foreach (self::required($cell) as $key) {
            $row = $rows->get($key);
            $items[] = ['key' => $key, 'label' => self::ITEMS[$key]['label'], 'why' => self::ITEMS[$key]['why'], 'done' => $row !== null,
                'note' => $row?->note, 'confirmed_by' => $row?->confirmed_by, 'confirmed_at' => $row?->confirmed_at->toIso8601String()];
        }
        $done = count(array_filter($items, fn (array $i): bool => $i['done']));

        return ['cell' => $cell->key, 'region' => $cell->region, 'in_country' => self::inCountry($cell->region), 'complete' => $done === count($items),
            'done' => $done, 'total' => count($items), 'items' => $items];
    }

    public function confirm(string $cellId, string $key, string $note, string $by): void
    {
        $cell = $this->cell($cellId);
        if (! in_array($key, self::required($cell), true)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'This cell doesn’t need that safeguard.', ['errors' => ['key' => ['This cell doesn’t need that safeguard.']]]);
        }
        CellSafeguard::query()->updateOrCreate(['cell_id' => $cell->id, 'key' => $key], ['note' => $note, 'confirmed_by' => $by, 'confirmed_at' => now()]);
    }

    public function withdraw(string $cellId, string $key): void
    {
        CellSafeguard::query()->where('cell_id', $this->cell($cellId)->id)->where('key', $key)->delete();
    }

    public function complete(string $cellId): bool
    {
        return self::isComplete($this->cell($cellId));
    }

    public static function isComplete(Cell $cell): bool
    {
        $have = CellSafeguard::query()->where('cell_id', $cell->id)->pluck('key')->all();

        return array_diff(self::required($cell), $have) === [];
    }

    public function setStage(string $groupId, string $stage): void
    {
        $group = DirectoryGroup::query()->with('cell')->find($groupId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'No customer with this id.');
        $cell = $group->cell ?? throw new \LogicException('Group without a cell.');
        if ($stage !== 'setup' && ! $this->complete($cell->id)) {
            $missing = array_column(array_filter($this->checklist($cell->id)['items'], fn (array $i): bool => ! $i['done']), 'label');
            throw new ProblemException(409, 'safeguards-missing', 'Hosting safeguards not confirmed', "Real information can’t go into cell {$cell->key} yet. Still to confirm: ".implode('; ', $missing).'.', ['missing' => $missing]);
        }
        $this->cells->put($cell, "groups/{$groupId}/stage", ['stage' => $stage]);
        $group->forceFill(['stage' => $stage] + ($stage === 'live' && $group->went_live_at === null ? ['went_live_at' => now()] : []))->save();
    }

    private function cell(string $cellId): Cell
    {
        return Cell::query()->find($cellId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'No cell with this id.');
    }
}
