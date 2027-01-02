<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Engine;

use App\Support\Http\ProblemException;

/**
 * A workflow version's definition: a list of steps joined by "next" links,
 * starting at the trigger. Checked before it's saved, so the engine never
 * meets a broken workflow:
 *
 * - trigger:    event (see Triggers::ALL: job events and other modules' events), conditions, next
 * - task:       title, assign (who), due_in_minutes?, wait (bool), next
 * - condition:  match (all|any), conditions, then, else
 * - approval:   subject_type, title, amount (cents) or amount_field, details?, approved, rejected
 * - message:    to ("client" or a list of who), text, next
 * - escalation: to (list of who), text?, after_minutes? (working time), next
 * - handover:   to (who) or to_company, title?, next
 *
 * "Who" is {kind: job_owner | role | user, role?, id?}. Conditions are {field, op, value}.
 */
final readonly class Definition
{
    public const TYPES = ['trigger', 'task', 'condition', 'approval', 'message', 'escalation', 'handover'];

    /** Kept for callers; the full list is Triggers::ALL (R4). */
    public const EVENTS = ['job.created', 'job.status_changed', 'job.priority_changed'];

    public const OPS = ['is', 'is_not', 'in', 'not_in', 'contains', 'gt', 'gte', 'lt', 'lte', 'is_empty', 'is_not_empty'];

    /** Links each type may have, and which are required. */
    private const LINKS = [
        'trigger' => ['next' => false],
        'task' => ['next' => false],
        'condition' => ['then' => false, 'else' => false],
        'approval' => ['approved' => false, 'rejected' => false],
        'message' => ['next' => false],
        'escalation' => ['next' => false],
        'handover' => ['next' => false],
    ];

    /** @param array<string, array<string, mixed>> $steps by id */
    private function __construct(public array $steps, public string $start) {}

    /** @param array<string, mixed> $raw */
    public static function from(array $raw): self
    {
        $errors = [];
        $steps = [];
        foreach ((array) ($raw['steps'] ?? []) as $i => $step) {
            if (! is_array($step)) {
                $errors[] = 'Step '.($i + 1).' is not a step.';

                continue;
            }
            $id = (string) ($step['id'] ?? '');
            if (preg_match('/^[a-z0-9_-]{1,40}$/i', $id) !== 1) {
                $errors[] = 'Step '.($i + 1).' needs a short id (letters, numbers, - or _).';

                continue;
            }
            if (isset($steps[$id])) {
                $errors[] = "Two steps are called “{$id}”.";
            }
            $steps[$id] = $step;
        }
        $triggers = array_keys(array_filter($steps, fn (array $s): bool => ($s['type'] ?? '') === 'trigger'));
        if (count($triggers) !== 1) {
            $errors[] = 'A workflow needs exactly one trigger: what starts it.';
        }
        if (count($steps) > 60) {
            $errors[] = 'A workflow can have up to 60 steps.';
        }
        foreach ($steps as $id => $step) {
            $errors = [...$errors, ...self::check($id, $step, $steps)];
        }
        $start = $triggers[0] ?? '';
        if ($errors === [] && ($cycle = self::cycle($steps, $start)) !== null) {
            $errors[] = "Step “{$cycle}” leads back to itself. Workflows run forward only.";
        }
        if ($errors !== []) {
            throw new ProblemException(422, 'invalid-workflow', 'The workflow needs fixing', implode(' ', array_slice($errors, 0, 5)), ['errors' => $errors]);
        }

        return new self($steps, $start);
    }

    /** @return array<string, mixed> */
    public function step(string $id): array
    {
        return $this->steps[$id] ?? throw new \LogicException("No step {$id}");
    }

    /** @return array<string, mixed> */
    public function trigger(): array
    {
        return $this->steps[$this->start];
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  array<string, array<string, mixed>>  $all
     * @return list<string>
     */
    private static function check(string $id, array $step, array $all): array
    {
        $type = (string) ($step['type'] ?? '');
        if (! in_array($type, self::TYPES, true)) {
            return ["Step “{$id}” has an unknown type."];
        }
        $e = [];
        foreach (array_keys(self::LINKS[$type]) as $link) {
            $to = $step[$link] ?? null;
            if ($to !== null && (! is_string($to) || ! isset($all[$to]))) {
                $e[] = "Step “{$id}” leads to a step that doesn't exist.";
            }
            if (is_string($to) && ($all[$to]['type'] ?? '') === 'trigger') {
                $e[] = "Step “{$id}” can't lead back to the trigger.";
            }
        }
        $text = fn (string $key, int $max): bool => is_string($step[$key] ?? null) && trim($step[$key]) !== '' && mb_strlen($step[$key]) <= $max;
        switch ($type) {
            case 'trigger':
                if (! array_key_exists((string) ($step['event'] ?? ''), Triggers::ALL)) {
                    $e[] = 'The trigger needs an event, such as “a job is created”.';
                }
                $e = [...$e, ...self::conditions($id, $step['conditions'] ?? [])];
                break;
            case 'task':
                if (! $text('title', 200)) {
                    $e[] = "Task “{$id}” needs a title.";
                }
                $e = [...$e, ...self::who($id, $step['assign'] ?? null, true)];
                if (isset($step['due_in_minutes']) && (! is_int($step['due_in_minutes']) || $step['due_in_minutes'] < 1)) {
                    $e[] = "Task “{$id}” has a bad due time.";
                }
                break;
            case 'condition':
                $e = [...$e, ...self::conditions($id, $step['conditions'] ?? null, true)];
                break;
            case 'approval':
                if (! in_array($step['subject_type'] ?? null, ['quote', 'purchase', 'expense', 'discount', 'leave', 'contract', 'other'], true)) {
                    $e[] = "Approval “{$id}” needs a type (quote, purchase…).";
                }
                if (! $text('title', 200)) {
                    $e[] = "Approval “{$id}” needs a title.";
                }
                break;
            case 'message':
                if (! $text('text', 1000)) {
                    $e[] = "Message “{$id}” needs some text.";
                }
                $to = $step['to'] ?? null;
                if ($to !== 'client') {
                    $e = [...$e, ...self::whoList($id, $to)];
                }
                break;
            case 'escalation':
                $e = [...$e, ...self::whoList($id, $step['to'] ?? null)];
                if (isset($step['after_minutes']) && (! is_int($step['after_minutes']) || $step['after_minutes'] < 1)) {
                    $e[] = "Escalation “{$id}” has a bad waiting time.";
                }
                break;
            case 'handover':
                if (! isset($step['to']) && ! is_string($step['to_company'] ?? null)) {
                    $e[] = "Handover “{$id}” needs a person, a role or a company.";
                }
                if (isset($step['to'])) {
                    $e = [...$e, ...self::who($id, $step['to'], true)];
                }
                break;
        }

        return $e;
    }

    /** @return list<string> */
    private static function conditions(string $id, mixed $conditions, bool $required = false): array
    {
        if (! is_array($conditions) || ($required && $conditions === [])) {
            return $required ? ["Condition “{$id}” needs at least one test."] : [];
        }
        $e = [];
        foreach ($conditions as $c) {
            if (! is_array($c) || ! is_string($c['field'] ?? null) || preg_match('/^(job|event)\.[a-z0-9_.]{1,60}$/i', $c['field']) !== 1
                || ! in_array($c['op'] ?? null, self::OPS, true)) {
                $e[] = "Step “{$id}” has a test that isn't complete.";
            }
        }

        return $e;
    }

    /** @return list<string> */
    private static function who(string $id, mixed $who, bool $single): array
    {
        $ok = is_array($who) && match ($who['kind'] ?? null) {
            'job_owner' => true,
            'role' => is_string($who['role'] ?? null) && $who['role'] !== '',
            'user' => is_string($who['id'] ?? null) && preg_match('/^[0-9a-f-]{36}$/i', $who['id']) === 1,
            default => false,
        };

        return $ok ? [] : ["Step “{$id}” needs to say who."];
    }

    /** @return list<string> */
    private static function whoList(string $id, mixed $list): array
    {
        if (! is_array($list) || $list === [] || ! array_is_list($list)) {
            return ["Step “{$id}” needs to say who."];
        }
        $e = [];
        foreach ($list as $who) {
            $e = [...$e, ...self::who($id, $who, false)];
        }

        return array_values(array_unique($e));
    }

    /** @param array<string, array<string, mixed>> $steps */
    private static function cycle(array $steps, string $start): ?string
    {
        $state = [];
        $visit = function (string $id) use (&$visit, &$state, $steps): ?string {
            if (($state[$id] ?? 0) === 1) {
                return $id;
            }
            if (($state[$id] ?? 0) === 2) {
                return null;
            }
            $state[$id] = 1;
            foreach (['next', 'then', 'else', 'approved', 'rejected'] as $link) {
                $to = $steps[$id][$link] ?? null;
                if (is_string($to) && ($found = $visit($to)) !== null) {
                    return $found;
                }
            }
            $state[$id] = 2;

            return null;
        };

        return $visit($start);
    }
}
