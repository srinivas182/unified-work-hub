<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Work\Models\RecurringJob;
use App\Modules\Work\Models\TaskTemplate;
use App\Modules\Work\Services\JobReader;
use App\Modules\Work\Services\RecurringWork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Checklist templates and recurring jobs (Sprint 20G). */
final readonly class RecurringWorkController
{
    public function __construct(private RecurringWork $work) {}

    /**
     * Checklist templates.
     *
     * @response array{data: list<array{id: string, company_id: string, name: string, tasks: list<array{title: string, due_days: int|null}>}>}
     */
    public function templates(): JsonResponse
    {
        return response()->json(['data' => $this->work->templates()->map(fn (TaskTemplate $t): array => self::template($t))->values()->all()]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $this->validateTemplate($request, true);

        return response()->json(['data' => self::template($this->work->saveTemplate(null, (string) $data['company_id'], (string) $data['name'], self::tasks($data)))], 201);
    }

    public function updateTemplate(Request $request, string $template): JsonResponse
    {
        $data = $this->validateTemplate($request, false);

        return response()->json(['data' => self::template($this->work->saveTemplate($template, '', (string) $data['name'], self::tasks($data)))]);
    }

    public function destroyTemplate(string $template): Response
    {
        $this->work->deleteTemplate($template);

        return response()->noContent();
    }

    /**
     * Add a checklist to a job.
     *
     * @response array{added: int}
     */
    public function apply(Request $request, string $job, JobReader $jobs): JsonResponse
    {
        $data = $request->validate(['template_id' => ['required', 'uuid']]);

        return response()->json(['added' => $this->work->applyTemplate($jobs->find($job), (string) $data['template_id'])]);
    }

    /**
     * Recurring jobs.
     *
     * @response array{data: list<array<string, mixed>>}
     */
    public function recurring(): JsonResponse
    {
        return response()->json(['data' => $this->work->recurring()->map(fn (RecurringJob $r): array => self::recurringJob($r))->values()->all()]);
    }

    public function storeRecurring(Request $request): JsonResponse
    {
        return response()->json(['data' => self::recurringJob($this->work->saveRecurring(null, $this->recurringData($request)))], 201);
    }

    public function updateRecurring(Request $request, string $recurring): JsonResponse
    {
        return response()->json(['data' => self::recurringJob($this->work->saveRecurring($recurring, $this->recurringData($request)))]);
    }

    public function destroyRecurring(string $recurring): Response
    {
        $this->work->deleteRecurring($recurring);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function validateTemplate(Request $request, bool $creating): array
    {
        return $request->validate([
            'company_id' => [$creating ? 'required' : 'prohibited', 'uuid'],
            'name' => ['required', 'string', 'max:80'],
            'tasks' => ['required', 'array', 'min:1', 'max:'.RecurringWork::MAX_TASKS],
            'tasks.*.title' => ['required', 'string', 'max:200'],
            'tasks.*.due_days' => ['nullable', 'integer', 'min:-60', 'max:365'],
            // Who does it (Sprint 26-0): the job's owner (default), the person it's about, or a named person.
            'tasks.*.who' => ['nullable', 'string', 'regex:/^(owner|person|user:[0-9a-f-]{36})$/'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{title: string, due_days: int|null, who: string|null}>
     */
    private static function tasks(array $data): array
    {
        $out = [];
        foreach ((array) ($data['tasks'] ?? []) as $t) {
            if (is_array($t)) {
                $who = isset($t['who']) && is_string($t['who']) && $t['who'] !== 'owner' ? $t['who'] : null;
                $out[] = ['title' => trim((string) ($t['title'] ?? '')), 'due_days' => isset($t['due_days']) ? (int) $t['due_days'] : null, 'who' => $who];
            }
        }

        return $out;
    }

    /** @return array{company_id: string, title: string, description: string|null, job_type_id: string|null, priority: string, owner_id: string|null, template_id: string|null, every: int, unit: string, due_after_days: int|null, starts_on: Carbon, active: bool} */
    private function recurringData(Request $request): array
    {
        $d = $request->validate([
            'company_id' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'job_type_id' => ['nullable', 'uuid'],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'owner_id' => ['nullable', 'uuid'],
            'template_id' => ['nullable', 'uuid'],
            'every' => ['required', 'integer', 'min:1', 'max:52'],
            'unit' => ['required', Rule::in(RecurringJob::UNITS)],
            'due_after_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'starts_on' => ['required', 'date'],
            'active' => ['nullable', 'boolean'],
        ]);

        return [
            'company_id' => (string) $d['company_id'],
            'title' => (string) $d['title'],
            'description' => isset($d['description']) ? (string) $d['description'] : null,
            'job_type_id' => isset($d['job_type_id']) ? (string) $d['job_type_id'] : null,
            'priority' => isset($d['priority']) ? (string) $d['priority'] : 'normal',
            'owner_id' => isset($d['owner_id']) ? (string) $d['owner_id'] : null,
            'template_id' => isset($d['template_id']) ? (string) $d['template_id'] : null,
            'every' => (int) $d['every'],
            'unit' => (string) $d['unit'],
            'due_after_days' => isset($d['due_after_days']) ? (int) $d['due_after_days'] : null,
            'starts_on' => Carbon::parse((string) $d['starts_on']),
            'active' => (bool) ($d['active'] ?? true),
        ];
    }

    /** @return array{id: string, company_id: string, name: string, tasks: list<array{title: string, due_days: int|null}>} */
    private static function template(TaskTemplate $t): array
    {
        return ['id' => $t->id, 'company_id' => $t->company_id, 'name' => $t->name, 'tasks' => $t->tasks];
    }

    /** @return array<string, mixed> */
    private static function recurringJob(RecurringJob $r): array
    {
        return [
            'id' => $r->id, 'company_id' => $r->company_id, 'title' => $r->title, 'description' => $r->description,
            'job_type_id' => $r->job_type_id, 'priority' => $r->priority, 'owner_id' => $r->owner_id, 'template_id' => $r->template_id,
            'every' => $r->every, 'unit' => $r->unit, 'due_after_days' => $r->due_after_days, 'active' => $r->active,
            'next_run_at' => $r->next_run_at->toIso8601String(), 'last_run_at' => $r->last_run_at?->toIso8601String(), 'last_job_id' => $r->last_job_id,
        ];
    }
}
