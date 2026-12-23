<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Work\Services\Timeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Project timelines: drag jobs, link them, save a baseline (Sprint 24A, ADR-0054). */
final readonly class TimelineController
{
    public function __construct(private Timeline $timeline) {}

    /**
     * A company's projects (jobs with jobs inside them), with their span and progress.
     *
     * @response array{data: list<array{id: string, reference: string, title: string, status_category: string, starts_at: string|null, due_at: string|null, jobs: int, done: int, late: bool}>}
     */
    public function projects(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->timeline->projects((string) $data['company_id'])]);
    }

    /**
     * A project's timeline: its jobs, what waits for what, the critical path, spare days and the baseline.
     *
     * @response array{data: array<string, mixed>}
     */
    public function show(string $job): JsonResponse
    {
        return response()->json(['data' => $this->timeline->show($job)]);
    }

    /**
     * Moves or resizes a job. With `cascade`, jobs waiting for it are pushed later; the answer lists what moved, for undo.
     *
     * @response array{data: array{moved: list<array<string, mixed>>, timeline: array<string, mixed>}}
     */
    public function move(Request $request, string $job): JsonResponse
    {
        $data = $request->validate(['starts_at' => ['present', 'nullable', 'date'], 'due_at' => ['present', 'nullable', 'date'], 'cascade' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->timeline->move($job, isset($data['starts_at']) ? Carbon::parse((string) $data['starts_at']) : null,
            isset($data['due_at']) ? Carbon::parse((string) $data['due_at']) : null, (bool) ($data['cascade'] ?? true))]);
    }

    /**
     * Makes this job wait for another job in the same project (finish-to-start, with a lag in days).
     *
     * @response 201 array{data: array{moved: list<array<string, mixed>>, timeline: array<string, mixed>}}
     */
    public function link(Request $request, string $job): JsonResponse
    {
        $data = $request->validate(['depends_on_id' => ['required', 'uuid'], 'lag_days' => ['sometimes', 'integer', 'min:-30', 'max:365']]);

        return response()->json(['data' => $this->timeline->link($job, (string) $data['depends_on_id'], (int) ($data['lag_days'] ?? 0))], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function unlink(string $dependency): JsonResponse
    {
        return response()->json(['data' => $this->timeline->unlink($dependency)]);
    }

    /**
     * Puts a job into a project (or out with null), and marks it a milestone.
     *
     * @response array{data: array<string, mixed>}
     */
    public function project(Request $request, string $job): JsonResponse
    {
        $data = $request->validate(['project_id' => ['present', 'nullable', 'uuid'], 'milestone' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->timeline->setProject($job, isset($data['project_id']) ? (string) $data['project_id'] : null,
            array_key_exists('milestone', $data) ? (bool) $data['milestone'] : null)]);
    }

    /** @response array{data: array<string, mixed>} */
    public function baseline(string $job): JsonResponse
    {
        return response()->json(['data' => $this->timeline->saveBaseline($job)]);
    }
}
