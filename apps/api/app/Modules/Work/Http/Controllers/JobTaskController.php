<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Work\Http\Presenters\TaskPresenter;
use App\Modules\Work\Services\JobReader;
use App\Modules\Work\Services\JobTasks;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/** Tasks inside a job: the checklist (Sprint 20B, ADR-0037). */
final class JobTaskController extends Controller
{
    public function __construct(private JobTasks $tasks, private JobReader $reader, private TaskPresenter $presenter) {}

    /** Add a task to a job, optionally for someone and by a date. */
    public function store(Request $request, string $job): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:200'],
            'owner_id' => ['nullable', 'uuid'],
            'due_at' => ['nullable', 'date'],
        ]);
        $task = $this->tasks->add(
            $this->reader->find($job),
            (string) $data['title'],
            isset($data['owner_id']) ? (string) $data['owner_id'] : null,
            isset($data['due_at']) ? CarbonImmutable::parse((string) $data['due_at']) : null,
        );

        return response()->json(['data' => $this->presenter->one($task)], 201);
    }

    /** Change a task, or tick it off (`done`). The person it's for may tick it off themselves. */
    public function update(Request $request, string $task): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'min:2', 'max:200'],
            'owner_id' => ['sometimes', 'nullable', 'uuid'],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'done' => ['sometimes', 'boolean'],
        ]);
        $changes = [];
        if (array_key_exists('title', $data)) {
            $changes['title'] = (string) $data['title'];
        }
        if (array_key_exists('owner_id', $data)) {
            $changes['owner_id'] = $data['owner_id'] === null ? null : (string) $data['owner_id'];
        }
        if (array_key_exists('due_at', $data)) {
            $changes['due_at'] = $data['due_at'] === null ? null : (string) $data['due_at'];
        }
        if (array_key_exists('done', $data)) {
            $changes['done'] = (bool) $data['done'];
        }

        return response()->json(['data' => $this->presenter->one($this->tasks->update($this->tasks->find($task), $changes))]);
    }

    public function destroy(string $task): Response
    {
        $this->tasks->delete($this->tasks->find($task));

        return response()->noContent();
    }

    /** Put a job's tasks in a new order (task ids, top first). */
    public function reorder(Request $request, string $job): Response
    {
        $data = $request->validate(['order' => ['required', 'array', 'max:100'], 'order.*' => ['uuid']]);
        $this->tasks->reorder($this->reader->find($job), array_values(array_map(strval(...), (array) $data['order'])));

        return response()->noContent();
    }

    /**
     * My tasks.
     *
     * Open tasks given to me, in every job I can see, soonest due first.
     */
    public function mine(): JsonResponse
    {
        return response()->json(['data' => $this->presenter->withJobs($this->tasks->mine())]);
    }
}
