<?php

declare(strict_types=1);

namespace App\Modules\Setup\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Compliance\Contracts\ComplianceStarters;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Organisation\Contracts\CompanyWording;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Routing\Contracts\RoutingDrafts;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Workflows\Contracts\WorkflowStarters;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleSwitches;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Applies the parts of a suggestion the owner kept. Each part goes through
 * the module that owns it, with the owner's own permissions; a part they may
 * not change is reported, not forced. Workflows start as drafts (off) and
 * routing words as a proposal for the group admin, so nothing runs by itself.
 */
final readonly class SetupApplier
{
    /** Statuses for work that is quoted before it starts (big-quote starter uses "quoted"). */
    public const QUOTED_STATUSES = [
        ['key' => 'to-do', 'name' => 'To do', 'category' => 'open'],
        ['key' => 'quoted', 'name' => 'Quoted', 'category' => 'active'],
        ['key' => 'in-progress', 'name' => 'In progress', 'category' => 'active'],
        ['key' => 'waiting', 'name' => 'Waiting', 'category' => 'active'],
        ['key' => 'done', 'name' => 'Done', 'category' => 'done'],
        ['key' => 'cancelled', 'name' => 'Cancelled', 'category' => 'cancelled'],
    ];

    public function __construct(
        private Access $access,
        private PackCatalogue $packs,
        private CompanyWording $wording,
        private Jobs $jobs,
        private WorkflowStarters $starters,
        private RoutingDrafts $routing,
        private Organisations $organisations,
        private AuditTrail $audit,
        private ModuleSwitches $modules,
        private ComplianceStarters $compliance,
    ) {}

    /**
     * @param  array{pack: string, wording: bool, job_types: list<array{key: string, name: string, statuses: string|null, fields: list<array<string, mixed>>}>, workflows: list<string>, routing_words: list<string>}  $input
     * @return list<array{part: string, done: bool, text: string, link: string|null}>
     */
    public function apply(string $companyId, array $input): array
    {
        if ($this->access->isGuestIn($companyId) || ! in_array($companyId, $this->access->companiesWhere('setup.company.run'), true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t set up this company.');
        }
        $pack = $this->packs->find($input['pack']) ?? throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose one of the industry packs.', ['errors' => ['pack' => ['Choose one of the industry packs.']]]);
        $company = $this->organisations->companyNames()[$companyId] ?? 'the company';
        $results = [];

        if ($input['wording']) {
            $key = $pack['wording'] ?? null;
            $terms = is_string($key) ? array_map(strval(...), (array) (config("uwh.wording_presets.{$key}.terms") ?? [])) : [];
            $results[] = $this->attempt('wording', function () use ($companyId, $terms): array {
                if ($terms === []) {
                    return ['No special words for this industry.', null];
                }
                $this->wording->apply($companyId, $terms);

                return ['Your words are set: '.implode(', ', array_unique(array_values($terms))).'.', '/settings/companies/'.$companyId];
            });
        }
        foreach ($input['job_types'] as $type) {
            $statuses = $type['statuses'] === 'quoted' ? self::QUOTED_STATUSES : null;
            $results[] = $this->attempt('job_type', function () use ($companyId, $type, $statuses): array {
                $this->jobs->defineJobType($companyId, $type['key'], $type['name'], $statuses, $type['fields']);
                $n = count($type['fields']);

                return ["“{$type['name']}” job form with {$n} ".($n === 1 ? 'detail' : 'details').'.', '/settings/job-forms'];
            });
        }
        // Sprint 27B: the pack's own modules (e.g. Construction site) are switched on.
        foreach (array_filter((array) ($pack['modules'] ?? []), 'is_string') as $module) {
            $results[] = $this->attempt('module', function () use ($companyId, $module): array {
                $on = $this->modules->turnOn($module, $companyId);

                return [$on === [] ? 'The modules this industry uses are on.' : implode(' and ', $on).' switched on.', '/settings/modules'];
            });
        }
        // Sprint 44C: the industry's ready-made compliance checks (fridge temperatures, machine guards ...), when Compliance is on.
        $checks = array_values(array_filter((array) ($pack['checks'] ?? []), 'is_string'));
        if ($checks !== [] && $this->modules->isOn('compliance', $companyId)) {
            $results[] = $this->attempt('checks', function () use ($companyId, $checks): array {
                $added = $this->compliance->addStarters($companyId, $checks);

                return [$added === [] ? 'Your compliance checks were already there.' : 'Checks ready: '.implode(', ', $added).'.', '/compliance'];
            });
        }
        foreach ($input['workflows'] as $key) {
            $results[] = $this->attempt('workflow', function () use ($companyId, $key): array {
                $made = $this->starters->draftFromStarter($companyId, $key);

                return ["Workflow “{$made['name']}” is ready to test. It stays off until you switch it on.", '/workflows/'.$made['id']];
            });
        }
        if ($input['routing_words'] !== []) {
            $results[] = $this->attempt('routing', function () use ($companyId, $company, $input): array {
                $id = $this->routing->propose($companyId, "Requests for {$company}", $input['routing_words']);

                return [$id === null ? 'No words to propose.' : 'Words for sending requests to you were proposed to the group admin: '.implode(', ', $input['routing_words']).'.', null];
            });
        }
        $this->audit->record('setup.company.applied', 'company', $companyId, $companyId, ['after' => ['pack' => $input['pack'], 'done' => count(array_filter($results, fn (array $r): bool => $r['done']))]]);

        return $results;
    }

    /**
     * @param  \Closure(): array{0: string, 1: string|null}  $work
     * @return array{part: string, done: bool, text: string, link: string|null}
     */
    private function attempt(string $part, \Closure $work): array
    {
        try {
            [$text, $link] = $work();

            return ['part' => $part, 'done' => true, 'text' => $text, 'link' => $link];
        } catch (ProblemException $e) {
            return ['part' => $part, 'done' => false, 'text' => 'Not done: '.$e->getMessage(), 'link' => null];
        } catch (AuthorizationException) {
            return ['part' => $part, 'done' => false, 'text' => 'Not done: you aren’t allowed to change this. Ask the company owner.', 'link' => null];
        }
    }
}
