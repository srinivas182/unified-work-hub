<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\LaunchScopeItem;
use App\Modules\Hq\Models\PlatformSetting;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleManifest;
use App\Support\Modules\ModuleRegistry;

/**
 * HQ → Launch scope (Sprint 50, ADR-0143): every module and industry pack, marked in the
 * launch, later or out, with a note; core modules are always in. Confirming the scope
 * (milestone M8) needs every item decided and is recorded with who and when.
 */
final readonly class LaunchScope
{
    public const CONFIRMED = 'launch.scope_confirmed';

    public function __construct(private ModuleRegistry $modules, private HqAudit $audit) {}

    /** @return array{items: list<array<string, mixed>>, counts: array<string, int>, confirmed: array<string, mixed>|null} */
    public function board(): array
    {
        $saved = LaunchScopeItem::query()->get()->keyBy('key');
        $items = [];
        foreach ($this->modules->forRole(ModuleManifest::ROLE_CELL) as $m) {
            if ($m->key === 'platform') {
                continue;
            }
            $items[] = $this->present('module:'.$m->key, 'module', $m->name, $m->summary !== '' ? $m->summary : $m->description, $m->core, $saved->get('module:'.$m->key));
        }
        foreach ((array) config('uwh.industry_packs') as $key => $pack) {
            if (is_array($pack)) {
                $items[] = $this->present('pack:'.$key, 'pack', (string) ($pack['name'] ?? $key), (string) ($pack['description'] ?? ''), false, $saved->get('pack:'.$key));
            }
        }
        usort($items, fn (array $a, array $b): int => [$a['kind'], ! $a['core'], $a['name']] <=> [$b['kind'], ! $b['core'], $b['name']]);
        $counts = ['in' => 0, 'later' => 0, 'out' => 0, 'undecided' => 0, 'fit_confirmed' => 0, 'packs' => 0];
        foreach ($items as $i) {
            $counts[$i['decision'] ?? 'undecided']++;
            if ($i['kind'] === 'pack') {
                $counts['packs']++;
                $counts['fit_confirmed'] += $i['fit'] !== null ? 1 : 0;
            }
        }
        $confirmed = PlatformSetting::query()->where('key', self::CONFIRMED)->value('value');

        return ['items' => $items, 'counts' => $counts, 'confirmed' => is_string($confirmed) ? (array) json_decode($confirmed, true) : null];
    }

    public function decide(string $key, string $decision, ?string $note, HqStaff $staff): void
    {
        $this->assertKnown($key);
        if (str_starts_with($key, 'module:') && ($this->modules->get(substr($key, 7))->core ?? false) && $decision !== 'in') {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Core modules are always in: everything else is built on them.', ['errors' => ['decision' => ['Core modules are always in.']]]);
        }
        LaunchScopeItem::query()->updateOrCreate(['key' => $key], ['decision' => $decision, 'note' => $note, 'decided_by' => $staff->name]);
        $this->audit->record('hq.launch_scope.decided', 'launch_scope', $key, ['after' => ['decision' => $decision, 'note' => $note]], $staff);
    }

    /**
     * Several decisions at once, e.g. "everything still open is in".
     *
     * @param  list<array{key: string, decision: string, note?: string|null}>  $items
     */
    public function decideMany(array $items, HqStaff $staff): void
    {
        foreach ($items as $i) {
            $this->decide($i['key'], $i['decision'], $i['note'] ?? null, $staff);
        }
    }

    /** @return array<string, mixed> */
    public function confirm(HqStaff $staff): array
    {
        $board = $this->board();
        if ($board['counts']['undecided'] > 0) {
            throw new ProblemException(409, 'scope-open', 'Not everything is decided', "{$board['counts']['undecided']} modules or industries still need in, later or out.");
        }
        $record = ['at' => now()->toIso8601String(), 'by' => $staff->name, 'in' => $board['counts']['in'], 'later' => $board['counts']['later'], 'out' => $board['counts']['out']];
        PlatformSetting::query()->updateOrCreate(['key' => self::CONFIRMED], ['value' => json_encode($record, JSON_THROW_ON_ERROR), 'updated_by' => $staff->id]);
        $this->audit->record('hq.launch_scope.confirmed', 'launch_scope', null, ['after' => $record], $staff);

        return $record;
    }

    /**
     * Sprint 51: a founding business confirms an industry pack fits how they work.
     */
    public function confirmFit(string $key, ?string $business, ?string $note, HqStaff $staff): void
    {
        if (! str_starts_with($key, 'pack:')) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Only industries are confirmed by a founding business.', ['errors' => ['key' => ['Only industries are confirmed by a founding business.']]]);
        }
        $this->assertKnown($key);
        LaunchScopeItem::query()->updateOrCreate(['key' => $key], $business === null
            ? ['fit_confirmed_by' => null, 'fit_confirmed_on' => null, 'fit_note' => null]
            : ['fit_confirmed_by' => $business, 'fit_confirmed_on' => now('Africa/Johannesburg')->toDateString(), 'fit_note' => $note]);
        $this->audit->record($business === null ? 'hq.launch_scope.fit_withdrawn' : 'hq.launch_scope.fit_confirmed', 'launch_scope', $key, ['after' => ['business' => $business, 'note' => $note]], $staff);
    }

    /** @return array<string, mixed> */
    private function present(string $key, string $kind, string $name, string $about, bool $core, ?LaunchScopeItem $row): array
    {
        return ['key' => $key, 'kind' => $kind, 'name' => $name, 'about' => mb_substr($about, 0, 200), 'core' => $core,
            'decision' => $core ? 'in' : $row?->decision, 'note' => $row?->note, 'decided_by' => $core ? null : $row?->decided_by,
            'fit' => $row?->fit_confirmed_by !== null ? ['business' => $row->fit_confirmed_by, 'on' => $row->fit_confirmed_on?->toDateString(), 'note' => $row->fit_note] : null];
    }

    private function assertKnown(string $key): void
    {
        $known = str_starts_with($key, 'module:') ? $this->modules->has(substr($key, 7)) : (str_starts_with($key, 'pack:') && is_array(config('uwh.industry_packs.'.substr($key, 5))));
        if (! $known) {
            throw new ProblemException(404, 'not-found', 'Not found', 'No such module or industry.');
        }
    }
}
