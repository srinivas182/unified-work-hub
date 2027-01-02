<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Services;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Workflows\Engine\Definition;
use App\Modules\Workflows\Engine\Triggers;
use App\Support\Ai\LanguageModel;
use App\Support\Http\ProblemException;

/**
 * Turns an owner's own words (typed, or a transcribed voice note) into a
 * workflow DRAFT (ADR-0011: AI drafts, humans approve). The model only sees
 * the request and the company's vocabulary (roles, statuses, custom fields,
 * company names): no customer data. Its answer must pass the same checks as
 * anything built by hand; if it doesn't, it gets one chance to fix it.
 */
final readonly class Drafter
{
    private const ROLES = ['supervisor', 'company_owner', 'company_admin', 'finance', 'hr', 'staff', 'job_lead', 'group_owner', 'group_admin'];

    public function __construct(private LanguageModel $model, private Jobs $jobs, private Organisations $organisations) {}

    public function available(): bool
    {
        return $this->model->available();
    }

    /**
     * @param  array<string, mixed>|null  $current  the definition being changed, if any
     * @return array{name: string, definition: array<string, mixed>}
     */
    public function draft(string $request, ?string $companyId, ?array $current): array
    {
        $system = $this->instructions($companyId);
        $ask = $current === null
            ? "Make a workflow for this request:\n\n".trim($request)
            : "Here is the current workflow:\n".json_encode(['steps' => $current['steps'] ?? []], JSON_UNESCAPED_UNICODE)."\n\nChange it as asked, keeping everything else:\n\n".trim($request);
        $messages = [['role' => 'user', 'content' => $ask]];

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $answer = $this->model->complete($system, $messages);
            $json = $this->json($answer);
            try {
                if ($json === null) {
                    throw new ProblemException(422, 'invalid-workflow', 'Not a workflow', 'The answer was not a workflow in JSON.', ['errors' => ['The answer must be one JSON object with "name" and "steps".']]);
                }
                $definition = ['steps' => $this->layout(array_values((array) ($json['steps'] ?? [])))];
                Definition::from($definition);

                return ['name' => mb_substr(trim((string) ($json['name'] ?? 'New workflow')), 0, 100) ?: 'New workflow', 'definition' => $definition];
            } catch (ProblemException $e) {
                $errors = is_array($e->extra['errors'] ?? null) ? implode(' ', array_map(strval(...), $e->extra['errors'])) : $e->detail;
                $messages[] = ['role' => 'assistant', 'content' => $answer];
                $messages[] = ['role' => 'user', 'content' => "That workflow can't be used: {$errors} Reply with the corrected JSON only."];
            }
        }

        throw new ProblemException(422, 'draft-failed', 'Couldn’t make a draft', 'We couldn’t turn that into a workflow. Try again with a bit more detail, for example who should do what, and when.');
    }

    private function instructions(?string $companyId): string
    {
        $vocab = $companyId !== null ? $this->jobs->vocabulary($companyId) : ['statuses' => [], 'fields' => []];
        $companies = $this->organisations->currentGroup()->companies ?? [];
        $statuses = implode(', ', array_map(fn (array $s): string => "{$s['key']} (\"{$s['name']}\")", $vocab['statuses'])) ?: 'to-do, in-progress, waiting, done, cancelled';
        $fields = implode(', ', array_map(fn (array $f): string => "job.custom.{$f['key']} ({$f['label']}, {$f['type']}".($f['type'] === 'money' ? ', in rand' : '').')', $vocab['fields'])) ?: 'none';
        $companyList = implode(', ', array_map(fn (string $id, string $name): string => "{$id} = {$name}", array_keys($companies), $companies));
        $roles = implode(', ', self::ROLES);
        $events = implode(', ', Definition::EVENTS);
        $moreEvents = implode("\n", array_map(fn (string $k, array $t): string => "  {$k}: {$t['label']}".($t['fields'] !== [] ? ' (fields: '.implode(', ', array_map(fn (string $f, string $l): string => "{$f} = {$l}", array_keys($t['fields']), $t['fields'])).')' : ''),
            array_keys(Triggers::ALL), Triggers::ALL));
        $ops = implode(', ', Definition::OPS);

        return <<<TXT
You turn a business owner's description into a workflow for Unified Work Hub, a work-management system for South African businesses. A person will check your draft in a visual builder before it is switched on.

Reply with ONE JSON object and nothing else: {"name": "<short name>", "steps": [ ... ]}.

Steps run from exactly one trigger, forward only (never link back to an earlier step). Each step has a short "id" (letters, numbers, - or _) and a "type":
- trigger: {"event": one of the events below, "conditions": [...], "next": id}
- task: {"title": "...", "assign": WHO, "due_in_minutes": number (working minutes, optional), "wait": true|false, "next": id|null}
- condition: {"label": "...", "match": "all"|"any", "conditions": [...], "then": id|null, "else": id|null}
- approval: {"subject_type": quote|purchase|expense|discount|leave|contract|other, "title": "...", "amount_field": "job.custom.<money field>" (optional), "approved": id|null, "rejected": id|null}. Who approves comes from the company's approval rules, so never name approvers.
- message: {"to": "client" or [WHO, ...], "text": "...", "next": id|null}
- escalation: {"to": [WHO, ...], "text": "...", "after_minutes": number (optional: only if still open after this many working minutes), "next": id|null}
- handover: {"to": WHO, or "to_company": company id (with optional "to": WHO), "title": "..." (optional), "next": id|null}

WHO is {"kind": "job_owner"} or {"kind": "role", "role": one of [{$roles}]}.
A condition is {"field": ..., "op": one of [{$ops}], "value": ...}. Fields: job.priority (low, normal, high, urgent), job.status, job.source ("inbox" when it came by email or WhatsApp), job.title, event.to (the new status or priority for change triggers), and this company's custom fields: {$fields}.
Events that can start a workflow, with the fields their conditions can use (amounts are in rand; for an approval on an amount use "amount_field": "event.amount_cents"):
{$moreEvents}
For events that aren't about a job (invoices, payments, leave, expenses, deals, clients...), "job_owner" is whoever the workflow's small job is given to, so name a role instead.
This company's statuses: {$statuses}.
Companies in the group (for handover): {$companyList}.
Text may use {{job.reference}} and {{job.title}}. Write messages in plain, friendly South African English. Hours are working hours: "2 hours" is 120. Only include what was asked; don't invent extra steps.
TXT;
    }

    /** @return array<string, mixed>|null */
    private function json(string $answer): ?array
    {
        $start = strpos($answer, '{');
        $end = strrpos($answer, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $decoded = json_decode(substr($answer, $start, $end - $start + 1), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Places steps top to bottom, branches side by side, so the draft opens tidy in the builder.
     *
     * @param  list<mixed>  $steps
     * @return list<array<string, mixed>>
     */
    private function layout(array $steps): array
    {
        $steps = array_values(array_filter($steps, is_array(...)));
        $byId = [];
        foreach ($steps as $s) {
            if (is_string($s['id'] ?? null)) {
                $byId[$s['id']] = $s;
            }
        }
        $pos = [];
        $place = function (string $id, int $col, int $row) use (&$place, &$pos, $byId): int {
            if (isset($pos[$id]) || ! isset($byId[$id])) {
                return $row;
            }
            $pos[$id] = ['x' => 40 + $col * 300, 'y' => 30 + $row * 160];
            $s = $byId[$id];
            $branches = array_values(array_filter([$s['then'] ?? $s['approved'] ?? null, $s['else'] ?? $s['rejected'] ?? null], is_string(...)));
            if (in_array($s['type'] ?? '', ['condition', 'approval'], true)) {
                $last = $row;
                foreach ($branches as $i => $to) {
                    $last = max($last, $place($to, $col + $i, $row + 1));
                }

                return $last;
            }

            return is_string($s['next'] ?? null) ? $place($s['next'], $col, $row + 1) : $row;
        };
        $trigger = array_key_first(array_filter($byId, fn (array $s): bool => ($s['type'] ?? '') === 'trigger'));
        $last = $trigger !== null ? $place((string) $trigger, 0, 0) : 0;
        foreach ($steps as $i => $s) {
            $id = (string) ($s['id'] ?? '');
            $steps[$i]['ui'] = $pos[$id] ?? ['x' => 640, 'y' => 30 + (++$last) * 160];
        }

        return $steps;
    }
}
