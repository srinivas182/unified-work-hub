<?php

declare(strict_types=1);

namespace App\Modules\Assets\Services;

use App\Modules\Assets\Models\Asset;
use App\Modules\Assets\Models\Event;
use App\Modules\Assets\Models\Plan;
use App\Modules\Assets\Permissions;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The equipment and vehicle register (Sprint 41A, ADR-0115): what the
 * company owns, who has it, its state, and what's due for maintenance.
 */
final readonly class Register
{
    public function __construct(private AssetsAccess $access, private People $people, private AuditTrail $audit, private Maintenance $maintenance, private Fleet $fleet) {}

    /**
     * @return array{assets: list<array<string, mixed>>, summary: array{assets: int, value_minor: int, due: int, overdue: int, in_repair: int, vans_to_move: int}}
     */
    public function list(string $companyId, ?string $search, ?string $kind, bool $retired = false): array
    {
        $this->access->assertSee($companyId);
        $assets = Asset::query()->where('company_id', $companyId)
            ->when(! $retired, fn ($q) => $q->where('status', '<>', 'retired'), fn ($q) => $q->where('status', 'retired'))
            ->when($kind !== null, fn ($q) => $q->where('kind', $kind))
            ->when($search !== null && trim($search) !== '', function ($q) use ($search): void {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim((string) $search)).'%';
                $q->where(fn ($w) => $w->where('name', 'ilike', $term)->orWhere('tag', 'ilike', $term)->orWhere('serial', 'ilike', $term)->orWhere('registration', 'ilike', $term)
                    ->orWhere('make', 'ilike', $term)->orWhere('model', 'ilike', $term)->orWhere('category', 'ilike', $term));
            })
            ->orderBy('name')->limit(500)->get();
        $plans = Plan::query()->whereIn('asset_id', $assets->modelKeys())->where('active', true)->get()->groupBy('asset_id');
        $holders = $this->people->names(array_values(array_unique(array_filter($assets->pluck('holder_id')->all(), 'is_string'))));

        $rows = [];
        $summary = ['assets' => 0, 'value_minor' => 0, 'due' => 0, 'overdue' => 0, 'in_repair' => 0];
        foreach ($assets as $a) {
            [$worst, $next] = $this->standing($a, $plans[$a->id] ?? collect());
            $rows[] = [...$this->row($a, $holders), 'maintenance' => $worst, 'next' => $next];
            $summary['assets']++;
            $summary['value_minor'] += (int) ($a->cost_minor ?? 0);
            $summary['due'] += $worst === 'due' ? 1 : 0;
            $summary['overdue'] += $worst === 'overdue' ? 1 : 0;
            $summary['in_repair'] += $a->status === 'in_repair' ? 1 : 0;
        }

        return ['assets' => $rows, 'summary' => [...$summary, 'vans_to_move' => $this->fleet->vansToMove($companyId)]];
    }

    /**
     * What this person has (a van, a laptop, a drill), across their companies, for the phone (Sprint 41C).
     *
     * @return list<array<string, mixed>>
     */
    public function mine(): array
    {
        $assets = Asset::query()->whereIn('company_id', $this->access->visibleCompanies())->where('holder_id', $this->access->userId())
            ->where('status', '<>', 'retired')->orderByRaw("kind = 'vehicle' desc")->orderBy('name')->limit(100)->get();
        $plans = Plan::query()->whereIn('asset_id', $assets->modelKeys())->where('active', true)->get()->groupBy('asset_id');
        $names = $this->people->names([$this->access->userId()]);

        return array_values($assets->map(function (Asset $a) use ($plans, $names): array {
            [$worst, $next] = $this->standing($a, $plans[$a->id] ?? collect());

            return [...$this->row($a, $names), 'maintenance' => $worst, 'next' => $next];
        })->all());
    }

    /**
     * Finds the asset in a scanned label, a typed tag or a registration.
     *
     * @return array{id: string, name: string, tag: string}
     */
    public function lookup(string $code): array
    {
        $companies = $this->access->visibleCompanies();
        $id = Labels::idIn($code);
        $plain = self::registration($code);
        $a = $id !== null
            ? Asset::query()->whereIn('company_id', $companies)->find($id)
            : Asset::query()->whereIn('company_id', $companies)->where(fn ($q) => $q->where('tag', $plain)->orWhere('registration', $plain))->orderBy('created_at')->first();
        if (! $a instanceof Asset) {
            throw new ProblemException(404, 'not_found', 'Not found', 'Nothing here matches that label. Check the tag, or ask an admin to print a new label.');
        }

        return ['id' => $a->id, 'name' => $a->name, 'tag' => $a->tag];
    }

    /**
     * The worst state across an asset's plans and papers, and what's next.
     *
     * @param  Collection<int, Plan>  $plans
     * @return array{0: string, 1: array<string, mixed>|null}
     */
    private function standing(Asset $a, Collection $plans): array
    {
        $states = $plans->map(fn (Plan $p): array => $this->maintenance->state($p, $a))
            ->concat(array_map(fn (array $p): array => ['plan_id' => $p['key'], 'name' => $p['label'], 'state' => $p['state'], 'due_on' => $p['expires_on'],
                'due_meter' => null, 'left_days' => $p['left_days'], 'left_meter' => null, 'paper' => true], Fleet::papers($a)));
        $worst = $states->contains('state', 'overdue') ? 'overdue' : ($states->contains('state', 'due') ? 'due' : 'ok');
        /** @var array<string, mixed>|null $next */
        $next = $states->sortBy(fn (array $s): array => [['overdue' => 0, 'due' => 1, 'ok' => 2][$s['state']] ?? 3, $s['due_on'] ?? '9999'])->first();

        return [$worst, $next];
    }

    /** @return array<string, mixed> */
    public function show(string $assetId): array
    {
        $a = $this->asset($assetId);
        $plans = Plan::query()->where('asset_id', $a->id)->where('active', true)->orderBy('name')->get();
        $events = Event::query()->where('asset_id', $a->id)->orderByDesc('happened_on')->orderByDesc('seq')->limit(60)->get();
        $names = $this->people->names(array_values(array_unique(array_filter([$a->holder_id, ...$events->pluck('by_user')->all(), ...$plans->pluck('owner_id')->all()], 'is_string'))));

        return [...$this->row($a, $names),
            'plans' => array_values($plans->map(fn (Plan $p): array => [...$this->maintenance->present($p, $a), 'owner' => $p->owner_id !== null ? ($names[$p->owner_id] ?? null) : null])->all()),
            'events' => array_values($events->map(fn (Event $e): array => ['id' => $e->id, 'kind' => $e->kind, 'on' => $e->happened_on->toDateString(), 'meter' => $e->meter,
                'cost_minor' => $e->cost_minor, 'job_id' => $e->job_id, 'note' => $e->note, 'by' => $e->by_user !== null ? ($names[$e->by_user] ?? 'Someone') : 'Automatically'])->all()),
            'papers' => Fleet::papers($a),
            'can_manage' => $this->access->can(Permissions::MANAGE, $a->company_id),
            'can_maintain' => $this->access->can(Permissions::MAINTAIN, $a->company_id),
            'can_report' => $this->access->can(Permissions::REPORT, $a->company_id) || $this->access->can(Permissions::MAINTAIN, $a->company_id)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(string $companyId, array $data): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t add equipment for this company.');
        $this->assertHolder($companyId, $data);
        $a = DB::transaction(function () use ($companyId, $data): Asset {
            $tag = isset($data['tag']) && is_string($data['tag']) && trim($data['tag']) !== '' ? mb_strtoupper(trim($data['tag'])) : $this->nextTag($companyId);
            $this->assertRegistration($companyId, $data['registration'] ?? null, null);
            if (Asset::query()->where('company_id', $companyId)->where('tag', $tag)->exists()) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Another asset already has this tag.', ['errors' => ['tag' => ['Another asset already has this tag.']]]);
            }
            $a = Asset::query()->create([...$this->fields($data), 'company_id' => $companyId, 'tag' => $tag, 'created_by' => $this->access->userId(), 'papers_done' => [],
                'meter_read_at' => isset($data['meter_reading']) ? Carbon::now() : null]);
            if ($a->meter_reading !== null) {
                Event::query()->create(['company_id' => $companyId, 'asset_id' => $a->id, 'kind' => 'reading', 'happened_on' => Carbon::today('Africa/Johannesburg'), 'meter' => $a->meter_reading,
                    'note' => 'Starting reading', 'by_user' => $this->access->userId()]);
            }

            return $a;
        });
        $this->audit->record('assets.asset.created', 'asset', $a->id, $companyId, ['after' => ['tag' => $a->tag, 'name' => $a->name, 'kind' => $a->kind]]);
        $this->fleet->checkPapers($a);

        return $this->show($a->id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(string $assetId, array $data): array
    {
        $a = $this->asset($assetId);
        $this->access->assert(Permissions::MANAGE, $a->company_id, 'You can’t change equipment for this company.');
        unset($data['meter_reading']); // readings are added, not edited
        $this->assertHolder($a->company_id, $data);
        $fields = $this->fields($data);
        if (array_key_exists('tag', $data) && is_string($data['tag']) && trim($data['tag']) !== '') {
            $fields['tag'] = mb_strtoupper(trim($data['tag']));
            if (Asset::query()->where('company_id', $a->company_id)->where('tag', $fields['tag'])->whereKeyNot($a->id)->exists()) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Another asset already has this tag.', ['errors' => ['tag' => ['Another asset already has this tag.']]]);
            }
        }
        if (array_key_exists('registration', $fields)) {
            $this->assertRegistration($a->company_id, $fields['registration'], $a->id);
        }
        $before = $a->only(array_keys($fields));
        $a->fill($fields);
        $changed = $a->getDirty();
        $a->save();
        if ($changed !== []) {
            if (array_key_exists('status', $changed)) {
                Event::query()->create(['company_id' => $a->company_id, 'asset_id' => $a->id, 'kind' => 'status', 'happened_on' => Carbon::today('Africa/Johannesburg'),
                    'note' => self::STATUS_WORDS[$a->status] ?? $a->status, 'by_user' => $this->access->userId()]);
            }
            if (array_key_exists('holder_id', $changed)) {
                $who = $a->holder_id !== null ? ($this->people->names([$a->holder_id])[$a->holder_id] ?? 'someone') : null;
                Event::query()->create(['company_id' => $a->company_id, 'asset_id' => $a->id, 'kind' => 'assigned', 'happened_on' => Carbon::today('Africa/Johannesburg'),
                    'note' => $who !== null ? "Given to {$who}" : 'Handed back', 'by_user' => $this->access->userId()]);
            }
            $this->audit->record('assets.asset.changed', 'asset', $a->id, $a->company_id, ['before' => array_intersect_key($before, $changed), 'after' => $changed]);
            if (array_key_exists('status', $changed)) {
                $this->maintenance->reschedule($a->id);
            }
            if (array_intersect_key($changed, Fleet::PAPERS) !== [] || array_key_exists('status', $changed)) {
                $this->fleet->checkPapers($a);
            }
        }

        return $this->show($a->id);
    }

    public function asset(string $assetId): Asset
    {
        $a = Asset::query()->find($assetId);
        if ($a === null || ! $this->access->canSee($a->company_id)) {
            throw new ProblemException(404, 'not_found', 'Not found', 'That asset isn’t there, or you can’t see it.');
        }

        return $a;
    }

    public const STATUS_WORDS = ['in_use' => 'In use', 'in_repair' => 'In for repair', 'spare' => 'Spare', 'retired' => 'Retired'];

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    public function row(Asset $a, array $names): array
    {
        return ['id' => $a->id, 'company_id' => $a->company_id, 'tag' => $a->tag, 'name' => $a->name, 'kind' => $a->kind, 'category' => $a->category, 'make' => $a->make,
            'model' => $a->model, 'serial' => $a->serial, 'location' => $a->location, 'holder_id' => $a->holder_id, 'holder' => $a->holder_id !== null ? ($names[$a->holder_id] ?? null) : null,
            'status' => $a->status, 'bought_on' => $a->bought_on?->toDateString(), 'cost_minor' => $a->cost_minor, 'warranty_until' => $a->warranty_until?->toDateString(),
            'meter_unit' => $a->meter_unit, 'meter_reading' => $a->meter_reading, 'meter_read_at' => $a->meter_read_at?->toIso8601String(), 'notes' => $a->notes,
            'registration' => $a->registration, 'vin' => $a->vin, 'year' => $a->year, 'disc_expires_on' => $a->disc_expires_on?->toDateString(),
            'roadworthy_expires_on' => $a->roadworthy_expires_on?->toDateString(), 'insurance_expires_on' => $a->insurance_expires_on?->toDateString(), 'insurer' => $a->insurer];
    }

    /** A-0001, A-0002… (the highest number in use, plus one). */
    private function assertRegistration(string $companyId, mixed $registration, ?string $except): void
    {
        if (is_string($registration) && trim($registration) !== '' && Asset::query()->where('company_id', $companyId)->where('registration', self::registration($registration))
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists()) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'You already have a vehicle with this registration.', ['errors' => ['registration' => ['Already in use.']]]);
        }
    }

    /** "ca 123 456" → "CA 123 456" (spaces kept as written, letters in capitals). */
    public static function registration(string $r): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/', ' ', $r)));
    }

    /** @param array<string, mixed> $data */
    private function assertHolder(string $companyId, array $data): void
    {
        if (isset($data['holder_id']) && is_string($data['holder_id']) && ! $this->people->isAssignable($data['holder_id'], $companyId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose someone in this company.', ['errors' => ['holder_id' => ['Not in this company.']]]);
        }
    }

    private function nextTag(string $companyId): string
    {
        Asset::query()->where('company_id', $companyId)->lockForUpdate()->limit(1)->get();
        $max = Asset::query()->where('company_id', $companyId)->where('tag', '~', '^A-[0-9]+$')->selectRaw('max(substring(tag from 3)::int) as n')->value('n');

        return sprintf('A-%04d', ((int) $max) + 1);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $out = array_intersect_key($data, array_flip(['name', 'kind', 'category', 'make', 'model', 'serial', 'location', 'holder_id', 'status', 'bought_on', 'cost_minor',
            'warranty_until', 'meter_unit', 'meter_reading', 'notes', 'registration', 'vin', 'year', 'disc_expires_on', 'roadworthy_expires_on', 'insurance_expires_on', 'insurer']));
        foreach (['name', 'category', 'make', 'model', 'serial', 'location', 'notes', 'registration', 'vin', 'insurer'] as $k) {
            if (array_key_exists($k, $out) && is_string($out[$k])) {
                $out[$k] = trim($out[$k]) === '' ? null : trim($out[$k]);
            }
        }

        if (isset($out['registration']) && is_string($out['registration'])) {
            $out['registration'] = self::registration($out['registration']);
        }
        if (isset($out['vin']) && is_string($out['vin'])) {
            $out['vin'] = mb_strtoupper($out['vin']);
        }

        return $out;
    }
}
