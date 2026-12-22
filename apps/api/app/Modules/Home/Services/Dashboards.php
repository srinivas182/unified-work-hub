<?php

declare(strict_types=1);

namespace App\Modules\Home\Services;

use App\Modules\Approvals\Contracts\ApprovalsOverview;
use App\Modules\Documents\Contracts\DocumentsOverview;
use App\Modules\Home\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\InboxOverview;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Targets\Contracts\TimeTargets;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;

/**
 * Four dashboards built only from other modules' published figures:
 * - me: my jobs due today and late, approvals waiting for me, my late time targets;
 * - team: one company's open work by person, unassigned work, late work, unassigned messages;
 * - company: one company's numbers for the week and time target record;
 * - group: every company side by side (or one, with the company filter).
 * Which ones a person sees comes from home.dashboard.* permissions, so roles can be customised.
 */
final readonly class Dashboards
{
    public const VIEWS = ['me', 'team', 'company', 'group'];

    public function __construct(
        private Access $access,
        private Jobs $jobs,
        private TimeTargets $targets,
        private ApprovalsOverview $approvals,
        private InboxOverview $inbox,
        private DocumentsOverview $documents,
        private People $people,
        private Organisations $organisations,
    ) {}

    /** @return list<string> */
    public function views(): array
    {
        $views = $this->staffCompanies() !== [] ? ['me'] : [];
        if ($this->companiesFor(Permissions::TEAM) !== []) {
            $views[] = 'team';
        }
        if ($this->companiesFor(Permissions::COMPANY) !== []) {
            $views[] = 'company';
        }
        if ($this->access->allowsGroupWide(Permissions::GROUP)) {
            $views[] = 'group';
        }

        return $views;
    }

    /** @return array<string, mixed> */
    public function build(?string $view, ?string $companyId): array
    {
        $views = $this->views();
        if ($views === []) {
            throw new ProblemException(403, 'forbidden', 'No dashboard', 'There’s no dashboard for your role yet.');
        }
        $view ??= $views[count($views) - 1];
        if (! in_array($view, $views, true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see that dashboard.');
        }
        $names = $this->organisations->currentGroup()->companies ?? [];
        $choices = match ($view) {
            'team' => $this->companiesFor(Permissions::TEAM),
            'company' => $this->companiesFor(Permissions::COMPANY),
            'group' => array_keys($names),
            default => $this->staffCompanies(),
        };
        if ($companyId !== null && ! in_array($companyId, $choices, true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see that company’s dashboard.');
        }
        if (in_array($view, ['team', 'company'], true)) {
            $companyId ??= $choices[0] ?? null;
        }
        $companies = array_values(array_map(fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? $id], $choices));

        return ['view' => $view, 'views' => $views, 'company_id' => $companyId, 'companies' => $companies] + match ($view) {
            'me' => $this->me(),
            'team' => $this->team((string) $companyId),
            'company' => $this->company((string) $companyId),
            default => $this->group($companyId, $names),
        };
    }

    /** @return array<string, mixed> */
    private function me(): array
    {
        $mine = $this->jobs->list(['owner_id' => 'me'], 50);
        $targets = $this->targets->overview($this->staffCompanies(), array_map(fn (JobRef $j): string => $j->id, $mine));

        return [
            'jobs' => $this->jobs->stats(['owner_id' => 'me'])->toArray(),
            'trend' => $this->jobs->trend(['owner_id' => 'me']),
            'overdue' => $this->refs($this->jobs->list(['owner_id' => 'me', 'due' => 'overdue'], 5)),
            'due_today' => $this->refs($this->jobs->list(['owner_id' => 'me', 'due' => 'today'], 5)),
            'time_targets' => $this->trimTargets($targets),
            'late' => $this->refs($this->findAll($targets['late_job_ids'], 5)),
            'approvals' => $this->approvals->waitingForMe(5),
            'inbox' => $this->inbox->counts(),
        ];
    }

    /** @return array<string, mixed> */
    private function team(string $companyId): array
    {
        $stats = $this->jobs->stats(['company_id' => $companyId]);
        $targets = $this->targets->overview([$companyId]);
        $names = $this->people->names(array_values(array_filter(array_column($stats->byOwner, 'owner_id'))));

        return [
            'jobs' => $stats->toArray(),
            'trend' => $this->jobs->trend(['company_id' => $companyId]),
            'people' => array_map(fn (array $o): array => $o + ['name' => $o['owner_id'] === null ? 'Nobody yet' : ($names[$o['owner_id']] ?? 'Someone')], $stats->byOwner),
            'unassigned' => $this->refs($this->jobs->list(['company_id' => $companyId, 'unassigned' => true], 5)),
            'late' => $this->refs($this->findAll($targets['late_job_ids'], 8)),
            'time_targets' => $this->trimTargets($targets),
            'inbox' => $this->inbox->counts([$companyId]),
            'approvals' => $this->approvals->pending([$companyId]),
        ];
    }

    /** @return array<string, mixed> */
    private function company(string $companyId): array
    {
        $targets = $this->targets->overview([$companyId]);

        return [
            'jobs' => $this->jobs->stats(['company_id' => $companyId])->toArray(),
            'trend' => $this->jobs->trend(['company_id' => $companyId]),
            'time_targets' => $this->trimTargets($targets) + ['met_rate' => $this->rate($targets['met_30d'], $targets['missed_30d'])],
            'late' => $this->refs($this->findAll($targets['late_job_ids'], 5)),
            'approvals' => $this->approvals->pending([$companyId]),
            'inbox' => $this->inbox->counts([$companyId]),
            'documents' => $this->documents->counts([$companyId]),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function group(?string $companyId, array $names): array
    {
        $ids = $companyId !== null ? [$companyId] : array_keys($names);
        $stats = $this->jobs->stats(['company_id' => $companyId]);
        $targets = $this->targets->overview($ids);
        $approvals = $this->approvals->pending($ids);
        $rows = [];
        foreach ($ids as $id) {
            $j = $stats->byCompany[$id] ?? ['open' => 0, 'overdue' => 0, 'due_today' => 0, 'done_7d' => 0];
            $t = $targets['by_company'][$id] ?? ['late' => 0, 'at_risk' => 0, 'met_30d' => 0, 'missed_30d' => 0];
            $rows[] = ['company_id' => $id, 'name' => $names[$id] ?? $id] + $j + [
                'late' => $t['late'], 'at_risk' => $t['at_risk'], 'met_rate' => $this->rate($t['met_30d'], $t['missed_30d']),
                'approvals_pending' => $approvals['by_company'][$id] ?? 0,
            ];
        }

        return [
            'jobs' => $stats->toArray(),
            'trend' => $this->jobs->trend(['company_id' => $companyId]),
            'time_targets' => $this->trimTargets($targets) + ['met_rate' => $this->rate($targets['met_30d'], $targets['missed_30d'])],
            'approvals' => $approvals,
            'approvals_for_me' => $this->approvals->waitingForMe(5),
            'companies_table' => $rows,
            'late' => $this->refs($this->findAll($targets['late_job_ids'], 8)),
        ];
    }

    /** @return list<string> companies where the person is staff (not a guest) */
    public function staffCompanies(): array
    {
        return array_values(array_filter($this->access->companiesWhere('work.job.view'), fn (string $c): bool => ! $this->access->isGuestIn($c)))
            ?: array_values(array_filter($this->access->companiesWhere('work.job.view-own'), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    /** @return list<string> */
    private function companiesFor(string $permission): array
    {
        return array_values(array_filter($this->access->companiesWhere($permission), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    /**
     * @param  list<string>  $ids
     * @return list<JobRef>
     */
    private function findAll(array $ids, int $limit): array
    {
        $out = [];
        foreach (array_slice($ids, 0, $limit) as $id) {
            $ref = $this->jobs->find($id);
            if ($ref !== null) {
                $out[] = $ref;
            }
        }

        return $out;
    }

    /**
     * @param  list<JobRef>  $refs
     * @return list<array<string, mixed>>
     */
    private function refs(array $refs): array
    {
        $owners = $this->people->names(array_values(array_unique(array_filter(array_map(fn (JobRef $r): ?string => $r->ownerId, $refs)))));

        return array_map(fn (JobRef $r): array => $r->toArray() + ['owner_name' => $r->ownerId !== null ? ($owners[$r->ownerId] ?? null) : null], $refs);
    }

    /**
     * @param  array{late: int, at_risk: int, met_30d: int, missed_30d: int, late_job_ids: list<string>, by_company: array<string, mixed>}  $t
     * @return array{late: int, at_risk: int, met_30d: int, missed_30d: int}
     */
    private function trimTargets(array $t): array
    {
        return ['late' => $t['late'], 'at_risk' => $t['at_risk'], 'met_30d' => $t['met_30d'], 'missed_30d' => $t['missed_30d']];
    }

    private function rate(int $met, int $missed): ?int
    {
        return $met + $missed === 0 ? null : (int) round($met * 100 / ($met + $missed));
    }
}
