<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Http\Presenters\JobPresenter;
use App\Modules\Work\Http\Requests\JobFilters;
use App\Modules\Work\Http\Requests\JobInputRequest;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Permissions;
use App\Modules\Work\Services\BulkJobChanges;
use App\Modules\Work\Services\JobAccess;
use App\Modules\Work\Services\JobReader;
use App\Modules\Work\Services\JobService;
use App\Modules\Work\Services\JobTypes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class JobController
{
    public function __construct(
        private JobService $jobs,
        private JobReader $reader,
        private JobPresenter $presenter,
    ) {}

    /**
     * Jobs.
     *
     * The jobs you can see, as a list. Filter by company, type, status,
     * category, priority, owner ("me", "none" or a person), due ("overdue",
     * "today", "week"), watching, archived or text. Page with `next_cursor`.
     *
     * @response array{data: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function index(JobFilters $request): JsonResponse
    {
        $page = $this->reader->page($request->filters(), $request->string('sort', 'activity')->value(), $request->integer('per_page', 50));

        return response()->json(['data' => $this->presenter->list($page->items()), 'next_cursor' => $page->nextCursor()?->encode()]);
    }

    /**
     * Board.
     *
     * Jobs in columns: by status when one job type is chosen (`type`), by
     * category otherwise. Up to 50 per column, soonest due first.
     *
     * @response array{data: array{columns: list<array{key: string, name: string, category: string, jobs: list<array<string, mixed>>}>}}
     */
    public function board(JobFilters $request, JobTypes $types): JsonResponse
    {
        $filters = $request->filters();
        $byStatus = is_string($filters['type'] ?? null) && is_string($filters['company_id'] ?? null);
        $groups = $this->reader->board($filters, $byStatus);

        $columns = [];
        if ($byStatus) {
            $type = $types->find((string) $filters['type'], (string) $filters['company_id']);
            foreach ($type->statuses as $s) {
                $columns[] = ['key' => $s['key'], 'name' => $s['name'], 'category' => $s['category'], 'jobs' => $this->presenter->list($groups[$s['key']] ?? [])];
            }
        } else {
            foreach (['open' => 'To do', 'active' => 'In progress', 'done' => 'Done'] as $key => $name) {
                $columns[] = ['key' => $key, 'name' => $name, 'category' => $key, 'jobs' => $this->presenter->list($groups[$key] ?? [])];
            }
        }

        return response()->json(['data' => ['columns' => $columns]]);
    }

    /**
     * Create a job.
     *
     * It gets the next number for the company (e.g. EKA-42) and starts in its
     * type's first status. You own it unless you give it to someone.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function store(JobInputRequest $request): JsonResponse
    {
        $job = $this->jobs->create($request->string('company_id')->value(), $request->toInput());

        return response()->json(['data' => $this->reader->detail($this->reader->find($job->id))], 201);
    }

    /**
     * A job.
     *
     * With comments, files, who it is shared with and its history. Guests
     * never see internal notes.
     *
     * @response array{data: array<string, mixed>}
     */
    public function show(string $job): JsonResponse
    {
        return response()->json(['data' => $this->reader->detail($this->reader->find($job))]);
    }

    /** Change a job: title, description, status, priority, owner or dates. */
    public function update(JobInputRequest $request, string $job): JsonResponse
    {
        $this->jobs->update($this->reader->find($job), $request->toInput());

        return response()->json(['data' => $this->reader->detail($this->reader->find($job))]);
    }

    /** Archive a job (it can be restored). */
    public function archive(string $job): JsonResponse
    {
        $this->jobs->archive($this->reader->find($job), true);

        return response()->json(['status' => 'archived']);
    }

    /** Bring an archived job back. */
    public function restore(string $job): JsonResponse
    {
        $this->jobs->archive($this->reader->find($job), false);

        return response()->json(['status' => 'restored']);
    }

    /** Watch or stop watching a job (you get its updates). */
    public function watch(Request $request, string $job): JsonResponse
    {
        $request->validate(['watching' => ['required', 'boolean']]);
        $this->jobs->watch($this->reader->find($job), $request->boolean('watching'));

        return response()->json(['status' => 'ok']);
    }

    /**
     * People who can own jobs in a company.
     *
     * @response array{data: list<array{id: string, name: string}>}
     */
    public function assignable(string $company, People $people, JobAccess $access): JsonResponse
    {
        $access->assert(Permissions::JOB_VIEW, $company, 'You can’t see people in this company.');

        return response()->json(['data' => $people->assignable($company)]);
    }

    /**
     * Change many jobs.
     *
     * Priority, owner, due date or column (`category`: open, active, done)
     * for up to 100 jobs. Jobs you can't change are skipped and listed.
     *
     * @response array{data: array{changed: int, skipped: list<array{id: string, reference: string|null, reason: string}>}}
     */
    public function bulk(Request $request, BulkJobChanges $bulk): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.BulkJobChanges::MAX],
            'ids.*' => ['uuid'],
            'priority' => ['sometimes', Rule::in(Job::PRIORITIES)],
            'owner_id' => ['sometimes', 'nullable', 'uuid'],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'category' => ['sometimes', Rule::in(['open', 'active', 'done'])],
        ]);
        $changes = [];
        foreach (['priority', 'category'] as $key) {
            if (isset($data[$key])) {
                $changes[$key] = (string) $data[$key];
            }
        }
        foreach (['owner_id', 'due_at'] as $key) {
            if (array_key_exists($key, $data)) {
                $changes[$key] = $data[$key] === null ? null : (string) $data[$key];
            }
        }

        return response()->json(['data' => $bulk->apply(array_values(array_map(strval(...), (array) $data['ids'])), $changes)]);
    }
}
