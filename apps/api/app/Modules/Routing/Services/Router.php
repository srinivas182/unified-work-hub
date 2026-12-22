<?php

declare(strict_types=1);

namespace App\Modules\Routing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\InboxRouting;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Routing\Models\Check;
use App\Modules\Routing\Models\RoutedRequest;
use App\Modules\Routing\Models\RoutingRule;
use App\Modules\Routing\Models\RoutingSettings;
use App\Modules\Routing\Notifications\RequestsToSort;
use App\Modules\Targets\Contracts\WorkingTime;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The front door (Sprint 16, ADR-0031). A new request in the group's inbox
 * is matched against the group's rules (channel, mailbox, words) and, if
 * nothing matches, against the client list. One company: a job there, and
 * the conversation moves to that company's inbox. Several: one linked job
 * in each. None: it waits in triage, with a time limit and escalation.
 *
 * Routing is deterministic rules the group set up, not AI, so it takes
 * effect by itself (ADR-0011 covers AI output only).
 *
 * Callers run with every company of the group in scope.
 */
final readonly class Router
{
    public function __construct(
        private InboxRouting $inbox,
        private Jobs $jobs,
        private ClientDirectory $clients,
        private Matcher $matcher,
        private Assigner $assigner,
        private WorkingTime $workingTime,
        private Organisations $organisations,
        private People $people,
        private AuditTrail $audit,
        private RoutingLinks $links,
    ) {}

    public function settings(): RoutingSettings
    {
        return RoutingSettings::query()->first() ?? new RoutingSettings;
    }

    /**
     * Requests waiting in triage (soonest due first), or recent finished ones.
     *
     * @return Collection<int, RoutedRequest>
     */
    public function requests(bool $waiting): Collection
    {
        $query = RoutedRequest::query()->limit(50);
        $waiting
            ? $query->where('status', RoutedRequest::TRIAGE)->orderBy('due_at')
            : $query->where('status', '!=', RoutedRequest::TRIAGE)->latest('created_at');

        return $query->get()->toBase();
    }

    public function waitingCount(): int
    {
        return RoutedRequest::query()->where('status', RoutedRequest::TRIAGE)->count();
    }

    public function find(string $id): RoutedRequest
    {
        return RoutedRequest::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This request doesn’t exist.');
    }

    /** Routes a new conversation once; later messages in it are left alone. */
    public function route(string $conversationId): ?RoutedRequest
    {
        if (RoutedRequest::query()->where('conversation_id', $conversationId)->exists()) {
            return null;
        }
        $brief = $this->inbox->brief($conversationId);
        if ($brief === null || $brief['company_id'] !== null || $brief['job_id'] !== null) {
            return null; // already a company's, or already a job
        }
        $plan = $this->plan($brief);
        $settings = $this->settings();

        if ($plan['companies'] === [] || ! $settings->auto_route) {
            return $this->toTriage($conversationId, $plan, $settings);
        }

        $jobs = $this->makeJobs($brief, $plan['targets']);
        $split = count($jobs) > 1;

        return RoutedRequest::query()->create([
            'conversation_id' => $conversationId,
            'status' => $split ? RoutedRequest::SPLIT : RoutedRequest::ROUTED,
            'reason' => mb_substr($plan['reason'], 0, 500),
            'suggested' => $plan['companies'],
            'company_ids' => array_keys($jobs),
            'job_ids' => array_values($jobs),
        ]);
    }

    /**
     * What routing would do with a message, without doing it (for "try a message").
     *
     * @param  array{channel: string, mailbox_id: string|null, subject: string, text: string, contact_email: string|null, contact_phone: string|null}  $request
     * @return array{outcome: string, reason: string, companies: list<string>}
     */
    public function test(array $request): array
    {
        $plan = $this->plan($request);
        $outcome = $plan['companies'] === [] ? 'triage' : (count($plan['companies']) > 1 ? 'split' : 'routed');

        return ['outcome' => $this->settings()->auto_route || $outcome === 'triage' ? $outcome : 'triage', 'reason' => $plan['reason'], 'companies' => $plan['companies']];
    }

    /**
     * Sorting by hand from triage: one company, or several for linked jobs.
     *
     * @param  list<string>  $companyIds
     */
    public function sort(RoutedRequest $request, array $companyIds, bool $rememberClient, string $by): RoutedRequest
    {
        if ($request->status !== RoutedRequest::TRIAGE) {
            throw new ProblemException(409, 'already-sorted', 'Already sorted', 'Someone has already sorted this request.');
        }
        $known = $this->organisations->companyNames();
        $companyIds = array_values(array_unique($companyIds));
        if ($companyIds === [] || array_diff($companyIds, array_keys($known)) !== []) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose at least one company in your group.', ['errors' => ['company_ids' => ['Choose at least one company in your group.']]]);
        }
        $brief = $this->inbox->brief($request->conversation_id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This request is no longer in the inbox.');
        $targets = $this->targetsFromRules($companyIds);

        $request = DB::transaction(function () use ($request, $brief, $targets, $by): RoutedRequest {
            $jobs = $brief['job_id'] === null ? $this->makeJobs($brief, $targets) : [];
            $request->forceFill([
                'status' => RoutedRequest::SORTED,
                'company_ids' => array_keys($targets),
                'job_ids' => array_values($jobs),
                'decided_by' => $by,
                'decided_at' => now(),
            ])->save();
            Check::query()->whereKey($request->id)->delete();
            $this->audit->record('routing.request.sorted', 'routing_request', $request->id, null, ['after' => ['company_ids' => array_keys($targets)]]);

            return $request;
        });

        if ($rememberClient && count($companyIds) === 1 && ($brief['contact_email'] !== null || $brief['contact_phone'] !== null)) {
            $this->clients->remember($brief['contact_name'] ?? '', $brief['contact_email'], $brief['contact_phone'], $companyIds[0]);
        }

        return $request;
    }

    public function dismiss(RoutedRequest $request, string $by): RoutedRequest
    {
        if ($request->status !== RoutedRequest::TRIAGE) {
            throw new ProblemException(409, 'already-sorted', 'Already sorted', 'Someone has already sorted this request.');
        }
        $request->forceFill(['status' => RoutedRequest::DISMISSED, 'decided_by' => $by, 'decided_at' => now()])->save();
        Check::query()->whereKey($request->id)->delete();
        $this->audit->record('routing.request.dismissed', 'routing_request', $request->id);

        return $request;
    }

    /** Escalates a request that waited in triage past its time limit, once. */
    public function chase(RoutedRequest $request): void
    {
        Check::query()->whereKey($request->id)->delete();
        if ($request->status !== RoutedRequest::TRIAGE || $request->escalated_at !== null) {
            return;
        }
        $request->forceFill(['escalated_at' => now()])->save();
        $waiting = RoutedRequest::query()->where('status', RoutedRequest::TRIAGE)->count();
        $people = $this->groupPeople(['group_owner', 'group_admin']);
        if ($people !== []) {
            $this->people->notify($people, new RequestsToSort($waiting, true, $this->links->triage()));
        }
    }

    /**
     * Decides where a request should go and why, without changing anything.
     *
     * @param  array{channel: string, mailbox_id: string|null, subject: string, text: string, contact_email: string|null, contact_phone: string|null}  $request
     * @return array{companies: list<string>, targets: array<string, array{strategy: string, role?: string|null, skill?: string|null}>, reason: string}
     */
    private function plan(array $request): array
    {
        $names = $this->organisations->companyNames();
        $rules = RoutingRule::query()->orderBy('position')->orderBy('created_at')->get();
        $targets = [];
        $reasons = [];

        foreach ($this->matcher->matches($rules, $request) as $match) {
            $rule = $match['rule'];
            $ruleTargets = array_values(array_filter($rule->targets, fn (array $t): bool => isset($names[$t['company_id']])));
            if ($ruleTargets === []) {
                continue;
            }
            if ($rule->pick !== 'all' && count($ruleTargets) > 1) {
                $chosen = $this->assigner->company(array_column($ruleTargets, 'company_id'), $rule->pick, $rule->id);
                $ruleTargets = array_values(array_filter($ruleTargets, fn (array $t): bool => $t['company_id'] === $chosen));
            }
            foreach ($ruleTargets as $t) {
                if (! isset($targets[$t['company_id']])) {
                    $targets[$t['company_id']] = $t['assign'];
                    $reasons[] = "{$match['because']} → {$names[$t['company_id']]} (rule “{$rule->name}”)";
                }
            }
        }

        if ($targets === [] && $this->settings()->known_clients_first) {
            $client = $this->clients->findByContact($request['contact_email'], $request['contact_phone']);
            if ($client !== null && $client->homeCompanyId !== null && isset($names[$client->homeCompanyId])) {
                $targets[$client->homeCompanyId] = ['strategy' => 'workload'];
                $reasons[] = "known client {$client->name} → {$names[$client->homeCompanyId]}";
            }
        }

        return [
            'companies' => array_keys($targets),
            'targets' => $targets,
            'reason' => $reasons === [] ? 'Not sure: no rule or known client matched.' : ucfirst(implode('; ', $reasons)).'.',
        ];
    }

    /**
     * Who gets the job in each chosen company when sorting by hand: the first
     * rule naming that company says how; otherwise the least busy person.
     *
     * @param  list<string>  $companyIds
     * @return array<string, array{strategy: string, role?: string|null, skill?: string|null}>
     */
    private function targetsFromRules(array $companyIds): array
    {
        $targets = array_fill_keys($companyIds, ['strategy' => 'workload']);
        foreach (RoutingRule::query()->where('active', true)->orderBy('position')->get() as $rule) {
            foreach ($rule->targets as $t) {
                if (isset($targets[$t['company_id']]) && $targets[$t['company_id']] === ['strategy' => 'workload']) {
                    $targets[$t['company_id']] = $t['assign'];
                }
            }
        }

        return $targets;
    }

    /**
     * One job per company; jobs from one request are linked. A request for one
     * company moves to that company's inbox; a split one stays in the group's.
     *
     * @param  array{id: string, subject: string, text: string, contact_name: string|null, contact_email: string|null, contact_phone: string|null}  $brief
     * @param  array<string, array{strategy: string, role?: string|null, skill?: string|null}>  $targets
     * @return array<string, string> company id => job id
     */
    private function makeJobs(array $brief, array $targets): array
    {
        $address = $brief['contact_email'] ?? $brief['contact_phone'] ?? '';
        $from = $brief['contact_name'] !== null ? "{$brief['contact_name']} <{$address}>" : $address;
        $description = "From: {$from}\n\n".$brief['text'];
        $jobs = [];

        DB::transaction(function () use ($brief, $targets, $description, &$jobs): void {
            foreach ($targets as $companyId => $assign) {
                $owner = $this->assigner->person($companyId, $assign);
                $job = $this->jobs->createForWorkflow($companyId, $brief['subject'], $description, $owner, null, 'inbox', $brief['id'], $brief['subject']);
                $jobs[$companyId] = $job->id;
            }
            $ids = array_values($jobs);
            for ($i = 1; $i < count($ids); $i++) {
                $this->jobs->link($ids[0], $ids[$i]);
            }
            $first = (string) array_key_first($jobs);
            $this->inbox->attachJob($brief['id'], $jobs[$first], $first, count($jobs) === 1 ? $first : null);
        });

        return $jobs;
    }

    /** @param array{companies: list<string>, reason: string} $plan */
    private function toTriage(string $conversationId, array $plan, RoutingSettings $settings): RoutedRequest
    {
        $due = $this->workingTime->addMinutes(null, now(), max(5, $settings->triage_minutes));
        $request = RoutedRequest::query()->create([
            'conversation_id' => $conversationId,
            'status' => RoutedRequest::TRIAGE,
            'reason' => mb_substr($plan['companies'] !== [] ? 'Suggested: '.$plan['reason'] : $plan['reason'], 0, 500),
            'suggested' => $plan['companies'],
            'due_at' => $due,
        ]);
        Check::query()->create(['request_id' => $request->id, 'group_id' => $request->group_id, 'check_at' => $due]);
        $people = $this->groupPeople(['group_owner', 'group_admin', 'group_coordinator']);
        if ($people !== []) {
            $waiting = RoutedRequest::query()->where('status', RoutedRequest::TRIAGE)->count();
            $this->people->notify($people, new RequestsToSort($waiting, false, $this->links->triage()));
        }

        return $request;
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    private function groupPeople(array $roles): array
    {
        $people = [];
        foreach ($roles as $role) {
            $people = [...$people, ...$this->people->withRole($role, null)];
        }

        return array_values(array_unique($people));
    }
}
