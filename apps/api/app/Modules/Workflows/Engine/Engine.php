<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Engine;

use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Targets\Contracts\WorkingTime;
use App\Modules\Work\Contracts\Jobs;
use Carbon\CarbonImmutable;

/**
 * Walks a workflow from a step until it finishes or must wait (for an
 * approval, a task or a timer). The same walk serves live runs and test runs;
 * only the Effects differ. Every step leaves a plain-language line in the trace.
 */
final readonly class Engine
{
    private const MAX_STEPS = 60;

    public function __construct(private Jobs $jobs, private People $people, private WorkingTime $time, private Organisations $organisations) {}

    /**
     * Facts a step can test: job.* (live) and event.* (from the trigger).
     *
     * @param  array<array-key, mixed>  $event
     * @param  array<string, mixed>|null  $sampleJob
     * @return array<string, mixed>
     */
    public function facts(string $jobId, array $event, ?array $sampleJob = null): array
    {
        $job = $sampleJob;
        if ($job === null) {
            $brief = $this->jobs->brief($jobId);
            $job = $brief === null ? [] : [
                'id' => $brief->id, 'company_id' => $brief->companyId, 'reference' => $brief->reference, 'title' => $brief->title,
                'type' => $brief->typeKey, 'status' => $brief->status, 'status_name' => $brief->statusName, 'status_category' => $brief->statusCategory,
                'priority' => $brief->priority, 'owner_id' => $brief->ownerId, 'client' => $brief->client, 'source' => $brief->sourceModule,
                'custom' => $brief->customFields,
            ];
            if (($job['owner_id'] ?? null) !== null) {
                $job['owner'] = $this->people->names([(string) $job['owner_id']])[(string) $job['owner_id']] ?? null;
            }
        }
        $facts = [];
        foreach ($job as $k => $v) {
            if ($k === 'custom' && is_array($v)) {
                foreach ($v as $ck => $cv) {
                    $facts["job.custom.{$ck}"] = $cv;
                }
            } else {
                $facts["job.{$k}"] = $v;
            }
        }
        foreach ($event as $k => $v) {
            $facts['event.'.$k] = $v;
        }

        return $facts;
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array{step: string, outcome: string}|null  $resume  answer to what the run waited for
     * @return array{status: string, step: string|null, waiting: array{kind: string, ref?: string, at?: CarbonImmutable}|null, trace: list<array{step_id: string, type: string, outcome: string, summary: string}>}
     */
    public function advance(Definition $def, string $from, array $facts, Effects $fx, ?array $resume = null): array
    {
        $trace = [];
        $id = $from;
        for ($i = 0; $i < self::MAX_STEPS && $id !== null; $i++) {
            $step = $def->step($id);
            $type = (string) $step['type'];
            $answer = $resume !== null && $resume['step'] === $id ? $resume['outcome'] : null;
            $resume = null;
            [$outcome, $summary, $next, $wait] = $this->run($type, $step, $facts, $fx, $answer);
            $trace[] = ['step_id' => $id, 'type' => $type, 'outcome' => $outcome, 'summary' => $summary];
            if ($wait !== null) {
                return ['status' => 'waiting', 'step' => $id, 'waiting' => $wait, 'trace' => $trace];
            }
            $id = $next;
        }

        return ['status' => $id === null ? 'done' : 'failed', 'step' => $id, 'waiting' => null, 'trace' => $trace];
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  array<string, mixed>  $facts
     * @return array{0: string, 1: string, 2: string|null, 3: array{kind: string, ref?: string, at?: CarbonImmutable}|null}
     */
    private function run(string $type, array $step, array $facts, Effects $fx, ?string $answer): array
    {
        $next = isset($step['next']) && is_string($step['next']) ? $step['next'] : null;
        $company = (string) ($facts['job.company_id'] ?? '');
        $fill = fn (string $key): string => Conditions::fill((string) ($step[$key] ?? ''), $facts);

        switch ($type) {
            case 'trigger':
                return ['done', 'Started: '.$this->eventText((string) $step['event'], $facts).'.', $next, null];

            case 'condition':
                $yes = Conditions::match((array) $step['conditions'], $facts, (string) ($step['match'] ?? 'all'));

                return [$yes ? 'yes' : 'no', ($step['label'] ?? 'Check').': '.($yes ? 'yes' : 'no').'.', $yes ? ($step['then'] ?? null) : ($step['else'] ?? null), null];

            case 'task':
                $title = $fill('title');
                if ($answer !== null) {
                    return ['done', "Task “{$title}” is done.", $next, null];
                }
                $owner = $this->pick($step['assign'] ?? null, $facts);
                $due = isset($step['due_in_minutes']) ? CarbonImmutable::instance($this->time->addMinutes($company, now(), (int) $step['due_in_minutes'])) : null;
                $jobId = $fx->createTask($title, $owner, $due, (string) ($facts['job.priority'] ?? 'normal'));
                $who = $owner !== null ? ($this->people->names([$owner])[$owner] ?? 'someone') : 'nobody yet';
                $summary = "Created task “{$title}” for {$who}".($due !== null ? ', due '.$due->setTimezone('Africa/Johannesburg')->format('D H:i') : '').'.';
                if (! ($step['wait'] ?? false)) {
                    return ['done', $summary, $next, null];
                }
                $sim = $fx->simulated('task', $step);

                return $sim !== null ? ['done', $summary.' Assumed done.', $next, null] : ['waiting', $summary.' Waiting for it to be done.', null, ['kind' => 'task', 'ref' => $jobId]];

            case 'approval':
                $title = $fill('title');
                if ($answer === null) {
                    $amount = isset($step['amount']) && is_int($step['amount']) ? $step['amount'] : null;
                    if ($amount === null && is_string($step['amount_field'] ?? null) && is_numeric($facts[$step['amount_field']] ?? null)) {
                        $amount = (int) round((float) $facts[$step['amount_field']] * 100);
                    }
                    $ref = $fx->askApproval((string) $step['subject_type'], $title, $amount, isset($step['details']) ? $fill('details') : null);
                    $answer = $fx->simulated('approval', $step);
                    if ($answer === null) {
                        return ['waiting', "Asked for approval: {$title}. Waiting for the answer.", null, ['kind' => 'approval', 'ref' => $ref]];
                    }
                }
                $ok = $answer === 'approved';

                return [$ok ? 'approved' : 'rejected', ($ok ? 'Approved: ' : 'Not approved: ').$title.'.', $ok ? ($step['approved'] ?? null) : ($step['rejected'] ?? null), null];

            case 'message':
                $text = $fill('text');
                if (($step['to'] ?? null) === 'client') {
                    $result = $fx->tellClient($text);
                    $why = ['no_conversation' => 'the job didn’t come from an email or WhatsApp', 'window_closed' => 'WhatsApp only allows templates after 24 hours', 'failed' => 'it couldn’t be sent'];

                    return $result === 'sent' ? ['done', "Told the client: “{$text}”", $next, null] : ['skipped', "Didn’t message the client: {$why[$result]}.", $next, null];
                }
                $to = $this->all((array) $step['to'], $facts);
                $fx->notify($to, (string) ($facts['job.reference'] ?? 'Job').': '.mb_strimwidth($text, 0, 80, '…'), [$text]);

                return ['done', 'Told '.$this->names($to).": “{$text}”", $next, null];

            case 'escalation':
                if (isset($step['after_minutes']) && $answer === null) {
                    $sim = $fx->simulated('timer', $step);
                    if ($sim === null) {
                        $at = CarbonImmutable::instance($this->time->addMinutes($company, now(), (int) $step['after_minutes']));

                        return ['waiting', 'Waiting '.$this->hours((int) $step['after_minutes']).' of working time before escalating.', null, ['kind' => 'timer', 'at' => $at]];
                    }
                    $answer = $sim;
                }
                if ($answer === 'closed' || ($answer === 'fired' && ! in_array($facts['job.status_category'] ?? '', ['open', 'active'], true))) {
                    return ['skipped', 'No escalation needed: the job is finished.', $next, null];
                }
                $to = $this->all((array) $step['to'], $facts);
                $text = isset($step['text']) ? $fill('text') : 'This job needs attention.';
                $lines = [$text, 'Job: '.($facts['job.reference'] ?? '').' “'.($facts['job.title'] ?? '').'”. Priority: '.ucfirst((string) ($facts['job.priority'] ?? 'normal')).'. Status: '.($facts['job.status_name'] ?? '').'. Owner: '.($facts['job.owner'] ?? 'nobody yet').'.'];
                $fx->notify($to, 'Escalated: '.($facts['job.reference'] ?? 'a job'), $lines);

                return ['done', 'Escalated to '.$this->names($to).'.', $next, null];

            case 'handover':
                if (is_string($step['to_company'] ?? null)) {
                    $target = $step['to_company'];
                    $names = $this->organisations->currentGroup()->companies ?? [];
                    $owner = isset($step['to']) ? $this->pick($step['to'], ['job.company_id' => $target] + $facts) : null;
                    $title = isset($step['title']) ? $fill('title') : (string) ($facts['job.title'] ?? '');
                    $fx->createInCompany($target, $title, 'Handed over from '.($facts['job.reference'] ?? '').': '.($facts['job.title'] ?? ''), $owner);

                    return ['done', 'Handed over to '.($names[$target] ?? 'another company')." as “{$title}”.", $next, null];
                }
                $owner = $this->pick($step['to'], $facts);
                if ($owner === null) {
                    return ['skipped', 'Nobody to hand over to.', $next, null];
                }
                $fx->handOver($owner);

                return ['done', 'Handed over to '.$this->names([$owner]).'.', $next, null];
        }

        return ['failed', 'Unknown step.', null, null];
    }

    /**
     * One person for a task or handover: the job owner, a named person, or the least busy person in a role.
     *
     * @param  array<string, mixed>  $facts
     */
    private function pick(mixed $who, array $facts): ?string
    {
        if (! is_array($who)) {
            return null;
        }
        $company = (string) ($facts['job.company_id'] ?? '');

        return match ($who['kind'] ?? null) {
            'job_owner' => isset($facts['job.owner_id']) ? (string) $facts['job.owner_id'] : null,
            'user' => (string) $who['id'],
            'role' => (function () use ($who, $company): ?string {
                $people = $this->people->withRole((string) $who['role'], str_starts_with((string) $who['role'], 'group_') ? null : $company);
                if ($people === []) {
                    return null;
                }
                $counts = $this->jobs->openCounts($people, $company);
                asort($counts);

                return (string) array_key_first($counts);
            })(),
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>  $list
     * @param  array<string, mixed>  $facts
     * @return list<string>
     */
    private function all(array $list, array $facts): array
    {
        $company = (string) ($facts['job.company_id'] ?? '');
        $ids = [];
        foreach ($list as $who) {
            if (! is_array($who)) {
                continue;
            }
            $ids = [...$ids, ...match ($who['kind'] ?? null) {
                'job_owner' => isset($facts['job.owner_id']) ? [(string) $facts['job.owner_id']] : [],
                'user' => [(string) $who['id']],
                'role' => $this->people->withRole((string) $who['role'], str_starts_with((string) $who['role'], 'group_') ? null : $company),
                default => [],
            }];
        }

        return array_values(array_unique($ids));
    }

    /** @param list<string> $ids */
    private function names(array $ids): string
    {
        if ($ids === []) {
            return 'nobody (no one has that role yet)';
        }
        $names = array_values($this->people->names($ids));

        return count($names) > 3 ? implode(', ', array_slice($names, 0, 3)).' and '.(count($names) - 3).' more' : implode(', ', $names);
    }

    /** @param array<string, mixed> $facts */
    private function eventText(string $event, array $facts): string
    {
        $ref = (string) ($facts['job.reference'] ?? 'a job');

        return match ($event) {
            'job.created' => "{$ref} was created",
            'job.status_changed' => "{$ref} moved to ".($facts['event.to_name'] ?? $facts['event.to'] ?? 'a new status'),
            'job.priority_changed' => "{$ref} became ".($facts['event.to'] ?? 'a new priority').' priority',
            default => $ref,
        };
    }

    private function hours(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $h === 0 ? "{$m} min" : ($m === 0 ? "{$h} h" : "{$h} h {$m} min");
    }
}
