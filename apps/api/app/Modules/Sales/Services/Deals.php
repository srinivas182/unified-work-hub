<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Identity\Contracts\People;
use App\Modules\Sales\Events\DealWon;
use App\Modules\Sales\Models\Deal;
use App\Modules\Sales\Models\ReminderDue;
use App\Modules\Sales\Models\Stage;
use App\Modules\Sales\Permissions;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Deals on the sales board (Sprint 21C, ADR-0045). Moving a deal to Won or
 * Lost closes it; moving it on resets "stuck" and the reminder.
 */
final readonly class Deals
{
    public function __construct(
        private SalesAccess $access,
        private Pipeline $pipeline,
        private People $people,
        private ClientDirectory $clients,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * The board: stages in order, each with its deals, total and weighted total.
     *
     * @return array<string, mixed>
     */
    public function board(string $companyId, ?string $ownerId, bool $closedToo = false): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s deals.');
        $stages = $this->pipeline->stages($companyId);
        $deals = Deal::query()->where('company_id', $companyId)
            ->when($ownerId !== null, fn ($q) => $q->where('owner_id', $ownerId))
            ->when(! $closedToo, fn ($q) => $q->where(fn ($q) => $q->where('status', 'open')->orWhere('closed_at', '>=', Carbon::now()->subDays(30))))
            ->orderBy('position')->orderByDesc('value_minor')->limit(500)->get();

        $owners = $this->people->names(array_values(array_unique(array_filter($deals->pluck('owner_id')->all()))));
        $clients = $this->clients->names(array_values(array_unique(array_filter($deals->pluck('client_id')->all()))));
        $now = Carbon::now();
        $columns = [];
        foreach ($stages as $stage) {
            $in = $deals->where('stage_id', $stage->id)->values();
            $total = (int) $in->sum('value_minor');
            $columns[] = Pipeline::present($stage) + [
                'deals' => $in->map(fn (Deal $d): array => self::present($d, $stage, $owners, $clients, $now))->all(),
                'count' => $in->count(),
                'total_minor' => $total,
                'weighted_minor' => intdiv($total * $stage->probability, 100),
            ];
        }
        $open = $deals->where('status', 'open');

        return [
            'company_id' => $companyId,
            'stages' => $columns,
            'summary' => [
                'open_count' => $open->count(),
                'open_minor' => (int) $open->sum('value_minor'),
                'forecast_minor' => (int) collect($columns)->where('kind', 'open')->sum('weighted_minor'),
                'stuck_count' => $open->filter(fn (Deal $d): bool => $d->isStuck($stages->firstWhere('id', $d->stage_id), $now))->count(),
                'won_minor_30d' => (int) $deals->where('status', 'won')->sum('value_minor'),
            ],
            'can_manage' => $this->access->can(Permissions::MANAGE, $companyId),
            'can_change_stages' => $this->access->can(Permissions::PIPELINE, $companyId),
        ];
    }

    /**
     * My open deals in every company, with each company's stages, for the
     * phone (Sprint 21E).
     *
     * @return array{deals: list<array<string, mixed>>, stages: array<string, list<array{id: string, name: string, kind: string}>>}
     */
    public function mine(): array
    {
        $me = $this->access->userId();
        $companies = $this->access->companies(Permissions::VIEW);
        $deals = Deal::query()->with('stage')->whereIn('company_id', $companies)->where('owner_id', $me)->where('status', 'open')
            ->orderByDesc('last_activity_at')->limit(200)->get();
        $clients = $this->clients->names(array_values(array_unique(array_filter($deals->pluck('client_id')->all()))));
        $now = Carbon::now();
        $stages = [];
        foreach (array_values(array_unique($deals->pluck('company_id')->all())) as $company) {
            $stages[(string) $company] = array_values($this->pipeline->stages((string) $company)
                ->map(fn (Stage $s): array => ['id' => $s->id, 'name' => $s->name, 'kind' => $s->kind])->all());
        }

        return [
            'deals' => array_values($deals->map(fn (Deal $d): array => self::present($d, $d->stage, [$me => ''], $clients, $now) + ['stage_name' => $d->stage?->name])->all()),
            'stages' => $stages,
        ];
    }

    /**
     * @param  array{title: string, value_minor: int, client_id: string|null, owner_id: string|null, expected_close_on: string|null, stage_id: string|null, source_module?: string|null, source_id?: string|null}  $data
     * @return array<string, mixed>
     */
    public function create(string $companyId, array $data): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t add deals for this company.');
        $stages = $this->pipeline->stages($companyId);
        $stage = $data['stage_id'] !== null ? $stages->firstWhere('id', $data['stage_id']) : $stages->firstWhere('kind', 'open');
        if (! $stage instanceof Stage || $stage->kind !== 'open') {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose an open stage.');
        }
        $this->assertClient($data['client_id']);
        $this->assertOwner($data['owner_id'], $companyId);
        $deal = DB::transaction(function () use ($companyId, $data, $stage): Deal {
            $deal = Deal::query()->create([
                'company_id' => $companyId, 'stage_id' => $stage->id, 'client_id' => $data['client_id'], 'title' => $data['title'],
                'value_minor' => $data['value_minor'], 'currency' => 'ZAR', 'status' => 'open', 'owner_id' => $data['owner_id'] ?? $this->access->userId(),
                'expected_close_on' => $data['expected_close_on'], 'source_module' => $data['source_module'] ?? null, 'source_id' => $data['source_id'] ?? null,
                'stage_entered_at' => Carbon::now(), 'last_activity_at' => Carbon::now(), 'created_by' => $this->access->userId(),
            ]);
            ReminderDue::track($deal, $stage);
            $this->audit->record('sales.deal.created', 'deal', $deal->id, $companyId, ['after' => ['title' => $deal->title, 'value_minor' => $deal->value_minor]]);

            return $deal;
        });

        return $this->presentOne($deal);
    }

    /**
     * Moves a deal or changes it. Only the fields given change.
     *
     * @param  array{stage_id?: string, title?: string, value_minor?: int, client_id?: string|null, owner_id?: string|null, expected_close_on?: string|null, position?: int}  $data
     * @return array<string, mixed>
     */
    public function update(string $id, array $data): array
    {
        $deal = $this->find($id);
        $this->access->assert(Permissions::MANAGE, $deal->company_id, 'You can’t change this company’s deals.');
        if (array_key_exists('client_id', $data)) {
            $this->assertClient($data['client_id']);
        }
        if (array_key_exists('owner_id', $data)) {
            $this->assertOwner($data['owner_id'], $deal->company_id);
        }
        DB::transaction(function () use ($deal, $data): void {
            $before = $deal->only(['stage_id', 'value_minor', 'owner_id', 'status']);
            if (isset($data['stage_id']) && $data['stage_id'] !== $deal->stage_id) {
                $stage = Stage::query()->where('company_id', $deal->company_id)->find($data['stage_id'])
                    ?? throw new ProblemException(422, 'validation', 'Some details need fixing', 'That stage isn’t on this board.');
                $deal->stage_id = $stage->id;
                $deal->stage_entered_at = Carbon::now();
                $deal->reminded_at = null;
                $deal->status = $stage->kind;
                $deal->closed_at = $stage->kind === 'open' ? null : Carbon::now();
                if ($stage->kind !== 'lost') {
                    $deal->lost_reason = null;
                }
            }
            $deal->fill(array_intersect_key($data, array_flip(['title', 'value_minor', 'client_id', 'owner_id', 'expected_close_on', 'position'])));
            $deal->last_activity_at = Carbon::now();
            $deal->save();
            ReminderDue::track($deal, Stage::query()->find($deal->stage_id));
            $action = match (true) {
                $before['status'] !== 'won' && $deal->status === 'won' => 'sales.deal.won',
                $before['status'] !== 'lost' && $deal->status === 'lost' => 'sales.deal.lost',
                default => 'sales.deal.updated',
            };
            $this->audit->record($action, 'deal', $deal->id, $deal->company_id, ['before' => $before, 'after' => $deal->only(['stage_id', 'value_minor', 'owner_id', 'status'])]);
        });

        return $this->presentOne($deal->refresh());
    }

    /** @return array<string, mixed> */
    public function close(string $id, bool $won, ?string $reason): array
    {
        $deal = $this->find($id);
        $stage = $this->pipeline->stages($deal->company_id)->firstWhere('kind', $won ? 'won' : 'lost')
            ?? throw new \LogicException('Board without a closing stage.');
        $wasWon = $this->pipeline->stages($deal->company_id)->firstWhere('id', $deal->stage_id)?->kind === 'won';
        $result = $this->update($id, ['stage_id' => $stage->id]);
        if ($won && ! $wasWon) {
            $group = (string) $this->tenancy->current()?->groupId;
            DB::afterCommit(fn () => DealWon::dispatch($group, $deal->company_id, $deal->id, (string) $deal->title, (int) $deal->value_minor));
        }
        if (! $won && $reason !== null) {
            Deal::query()->whereKey($id)->update(['lost_reason' => mb_substr($reason, 0, 200)]);
            $result['lost_reason'] = mb_substr($reason, 0, 200);
        }

        return $result;
    }

    public function delete(string $id): void
    {
        $deal = $this->find($id);
        $this->access->assert(Permissions::MANAGE, $deal->company_id, 'You can’t remove this company’s deals.');
        DB::transaction(function () use ($deal): void {
            ReminderDue::query()->whereKey($deal->id)->delete();
            $deal->delete();
            $this->audit->record('sales.deal.deleted', 'deal', $deal->id, $deal->company_id, ['before' => ['title' => $deal->title]]);
        });
    }

    /** @return array<string, mixed> */
    private function presentOne(Deal $deal): array
    {
        $stage = Stage::query()->find($deal->stage_id);
        $owners = $deal->owner_id !== null ? $this->people->names([$deal->owner_id]) : [];
        $clients = $deal->client_id !== null ? $this->clients->names([$deal->client_id]) : [];

        return self::present($deal, $stage, $owners, $clients, Carbon::now());
    }

    /**
     * @param  array<string, string>  $owners
     * @param  array<string, string>  $clients
     * @return array<string, mixed>
     */
    public static function present(Deal $d, ?Stage $stage, array $owners, array $clients, Carbon $now): array
    {
        return [
            'id' => $d->id, 'company_id' => $d->company_id, 'stage_id' => $d->stage_id, 'title' => $d->title,
            'value_minor' => $d->value_minor, 'currency' => $d->currency, 'status' => $d->status, 'lost_reason' => $d->lost_reason,
            'client' => $d->client_id !== null ? ['id' => $d->client_id, 'name' => $clients[$d->client_id] ?? ''] : null,
            'owner' => $d->owner_id !== null ? ['id' => $d->owner_id, 'name' => $owners[$d->owner_id] ?? ''] : null,
            'expected_close_on' => $d->expected_close_on?->toDateString(),
            'days_in_stage' => (int) $d->stage_entered_at->diffInDays($now),
            'days_quiet' => (int) $d->last_activity_at->diffInDays($now),
            'stuck' => $d->isStuck($stage, $now),
            'source' => $d->source_module !== null ? ['module' => $d->source_module, 'id' => $d->source_id] : null,
        ];
    }

    private function find(string $id): Deal
    {
        $deal = Deal::query()->find($id);
        if ($deal === null || ! $this->access->can(Permissions::VIEW, $deal->company_id)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That deal isn’t in a company you can see.');
        }

        return $deal;
    }

    private function assertClient(?string $clientId): void
    {
        if ($clientId !== null && ! $this->clients->exists($clientId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose one of your clients.', ['errors' => ['client_id' => ['Choose one of your clients.']]]);
        }
    }

    private function assertOwner(?string $ownerId, string $companyId): void
    {
        if ($ownerId !== null && ! $this->people->isAssignable($ownerId, $companyId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose someone in this company.', ['errors' => ['owner_id' => ['Choose someone in this company.']]]);
        }
    }
}
