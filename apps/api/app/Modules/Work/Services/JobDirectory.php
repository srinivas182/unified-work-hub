<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Contracts\JobBrief;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Work\Contracts\JobStats;
use App\Modules\Work\Data\JobInput;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobAttachment;
use App\Modules\Work\Models\JobComment;
use App\Modules\Work\Models\JobTask;
use App\Modules\Work\Models\JobType;
use App\Modules\Work\Models\JobWatcher;
use App\Modules\Work\Models\KeyDate;
use App\Modules\Work\Models\TaskTemplate;
use App\Modules\Work\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/** Work's published Jobs interface (see Contracts\Jobs). */
final readonly class JobDirectory implements Jobs
{
    public function __construct(private JobService $jobs, private JobAccess $access, private JobHistory $history, private JobQuery $query, private JobTypes $types, private WorkBetweenCompanies $between, private JobTasks $tasks, private People $people, private AttachmentService $attachments) {}

    public function createFromSource(string $companyId, string $title, ?string $description, string $sourceModule, string $sourceId, string $sourceLabel, ?string $ownerId = null, ?string $clientId = null): JobRef
    {
        $job = $this->jobs->create($companyId, new JobInput(
            title: mb_substr($title, 0, 200),
            description: $description,
            ownerSet: $ownerId !== null,
            ownerId: $ownerId,
            clientSet: $clientId !== null,
            clientId: $clientId,
        ), source: ['source_module' => $sourceModule, 'source_id' => $sourceId, 'source_label' => $sourceLabel]);

        return $this->ref($job->refresh());
    }

    public function ensureType(string $companyId, string $key, string $name, array $statuses, string $defaultStatus): string
    {
        $type = JobType::query()->where('company_id', $companyId)->where('key', $key)->whereNull('archived_at')->first();

        return ($type ?? $this->types->save(null, $companyId, $key, $name, $statuses, $defaultStatus, []))->id;
    }

    public function createJob(string $companyId, ?string $typeKey, string $title, ?string $description, string $priority, ?string $clientId, ?string $ownerId,
        string $sourceModule, string $sourceId, string $sourceLabel, bool $system = false): JobRef
    {
        $typeId = $typeKey !== null ? JobType::query()->where('company_id', $companyId)->where('key', $typeKey)->whereNull('archived_at')->value('id') : null;
        $job = $this->jobs->create($companyId, new JobInput(
            title: mb_substr($title, 0, 200), description: $description, priority: in_array($priority, Job::PRIORITIES, true) ? $priority : 'normal',
            jobTypeId: $typeId !== null ? (string) $typeId : null, ownerSet: true, ownerId: $ownerId, clientSet: $clientId !== null, clientId: $clientId,
        ), system: $system, source: ['source_module' => $sourceModule, 'source_id' => $sourceId, 'source_label' => $sourceLabel]);

        return $this->ref($job->refresh());
    }

    public function setStatus(string $jobId, string $status, bool $system = false): void
    {
        $job = Job::query()->with('type')->find($jobId);
        if (! $job instanceof Job || (! $system && ! $this->access->canView($job))) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That job isn’t available.');
        }
        $this->jobs->update($job, new JobInput(status: $status), $system);
    }

    public function complete(string $jobId, bool $system = false): bool
    {
        $job = Job::query()->with('type')->find($jobId);
        if (! $job instanceof Job || (! $system && ! $this->access->canView($job)) || ! in_array($job->status_category, ['open', 'active'], true)) {
            return false;
        }
        $type = $job->type;
        if (! $type instanceof JobType) {
            return false;
        }
        foreach ($type->statuses as $s) {
            if ($s['category'] === 'done') {
                $this->jobs->update($job, new JobInput(status: $s['key']), $system);

                return true;
            }
        }

        return false;
    }

    public function linkSameRequest(string $fromJobId, string $toJobId): void
    {
        $this->between->link($fromJobId, $toJobId);
    }

    public function idsOfType(string $companyId, string $typeKey, bool $openOnly, int $limit = 300): array
    {
        $typeIds = JobType::query()->where('company_id', $companyId)->where('key', $typeKey)->pluck('id');

        return array_values(Job::query()->where('company_id', $companyId)->whereIn('job_type_id', $typeIds)->whereNull('archived_at')
            ->when($openOnly, fn ($q) => $q->where(fn ($w) => $w->whereIn('status_category', ['open', 'active'])->orWhere('closed_at', '>=', now()->subDays(7))))
            ->orderByDesc('created_at')->limit($limit)->pluck('id')->map(fn ($id): string => (string) $id)->all());
    }

    public function findForPlatform(array $jobIds): array
    {
        if ($jobIds === []) {
            return [];
        }
        $out = [];
        foreach (Job::query()->with('type')->whereIn('id', $jobIds)->get() as $job) {
            $out[$job->id] = $this->ref($job);
        }

        return $out;
    }

    public function childIds(string $jobId): array
    {
        return array_values(Job::query()->where('parent_id', $jobId)->whereNull('archived_at')->pluck('id')->map(fn ($id): string => (string) $id)->all());
    }

    public function find(string $jobId): ?JobRef
    {
        $job = Job::query()->with('type')->find($jobId);

        return $job !== null && $this->access->canView($job) ? $this->ref($job) : null;
    }

    public function findMany(array $jobIds): array
    {
        if ($jobIds === []) {
            return [];
        }
        $refs = [];
        foreach ($this->access->visible(Job::query())->with('type')->whereIn('id', array_values(array_unique($jobIds)))->get() as $job) {
            $refs[$job->id] = $this->ref($job);
        }

        return $refs;
    }

    public function deadlines(\DateTimeInterface $from, \DateTimeInterface $to, ?string $ownerId): array
    {
        $query = $this->access->visible(Job::query())->with('type')->whereNull('archived_at')
            ->whereIn('status_category', ['open', 'active'])->whereBetween('due_at', [$from, $to]);
        if ($ownerId !== null) {
            $query->where('owner_id', $ownerId);
        }

        return array_values($query->orderBy('due_at')->limit(500)->get()->map(fn (Job $j): JobRef => $this->ref($j))->all());
    }

    public function deadlinesOwnedBy(string $userId, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return array_values(Job::query()->with('type')->whereNull('archived_at')->where('owner_id', $userId)
            ->whereIn('status_category', ['open', 'active'])->whereBetween('due_at', [$from, $to])
            ->orderBy('due_at')->limit(200)->get()->map(fn (Job $j): JobRef => $this->ref($j))->all());
    }

    public function note(string $jobId, string $type, array $data = [], bool $internal = true): void
    {
        $job = Job::query()->find($jobId);
        if ($job !== null) {
            $this->history->add($job, $type, $data, $internal ? 'internal' : 'everyone');
        }
    }

    public function stats(array $filters = []): JobStats
    {
        $base = fn () => $this->query->build(['company_id' => $filters['company_id'] ?? null, 'owner' => $filters['owner_id'] ?? null]);
        $tz = 'Africa/Johannesburg';
        $todayTo = now($tz)->endOfDay()->utc();
        $open = ['open', 'active'];

        $totals = $base()->toBase()->selectRaw(
            "count(*) filter (where status_category in ('open','active')) as open,
             count(*) filter (where status_category in ('open','active') and due_at < ?) as overdue,
             count(*) filter (where status_category in ('open','active') and due_at between ? and ?) as due_today,
             count(*) filter (where status_category in ('open','active') and owner_id is null) as unassigned,
             count(*) filter (where created_at >= ?) as created_7d,
             count(*) filter (where status_category = 'done' and closed_at >= ?) as done_7d",
            [now(), now(), $todayTo, now()->subDays(7), now()->subDays(7)],
        )->first();

        $byCompany = [];
        foreach ($base()->toBase()->selectRaw(
            "company_id, count(*) filter (where status_category in ('open','active')) as open,
             count(*) filter (where status_category in ('open','active') and due_at < ?) as overdue,
             count(*) filter (where status_category in ('open','active') and due_at between ? and ?) as due_today,
             count(*) filter (where status_category = 'done' and closed_at >= ?) as done_7d",
            [now(), now(), $todayTo, now()->subDays(7)],
        )->groupBy('company_id')->get() as $row) {
            $byCompany[(string) $row->company_id] = ['open' => (int) $row->open, 'overdue' => (int) $row->overdue, 'due_today' => (int) $row->due_today, 'done_7d' => (int) $row->done_7d];
        }

        $byOwner = [];
        foreach ($base()->whereIn('status_category', $open)->toBase()->selectRaw('owner_id, count(*) as open, count(*) filter (where due_at < ?) as overdue', [now()])
            ->groupBy('owner_id')->orderByRaw('count(*) desc')->limit(20)->get() as $row) {
            $byOwner[] = ['owner_id' => $row->owner_id !== null ? (string) $row->owner_id : null, 'open' => (int) $row->open, 'overdue' => (int) $row->overdue];
        }

        return new JobStats((int) ($totals->open ?? 0), (int) ($totals->overdue ?? 0), (int) ($totals->due_today ?? 0), (int) ($totals->unassigned ?? 0),
            (int) ($totals->created_7d ?? 0), (int) ($totals->done_7d ?? 0), $byCompany, $byOwner);
    }

    public function trend(array $filters = [], int $days = 14): array
    {
        $tz = 'Africa/Johannesburg';
        $from = now($tz)->startOfDay()->subDays($days - 1);
        $base = fn () => $this->query->build(['company_id' => $filters['company_id'] ?? null, 'owner' => $filters['owner_id'] ?? null])->toBase();
        $created = $base()->selectRaw("to_char(created_at at time zone 'UTC' at time zone ?, 'YYYY-MM-DD') as day, count(*) as n", [$tz])
            ->where('created_at', '>=', $from->utc())->groupBy('day')->pluck('n', 'day');
        $done = $base()->selectRaw("to_char(closed_at at time zone 'UTC' at time zone ?, 'YYYY-MM-DD') as day, count(*) as n", [$tz])
            ->where('status_category', 'done')->where('closed_at', '>=', $from->utc())->groupBy('day')->pluck('n', 'day');
        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->setTimezone($tz)->addDays($i)->format('Y-m-d');
            $series[] = ['date' => $day, 'created' => (int) ($created[$day] ?? 0), 'done' => (int) ($done[$day] ?? 0)];
        }

        return $series;
    }

    public function list(array $filters, int $limit = 10): array
    {
        $q = $this->query->build(['company_id' => $filters['company_id'] ?? null, 'owner' => $filters['owner_id'] ?? (! empty($filters['unassigned']) ? 'none' : null), 'due' => $filters['due'] ?? null, 'open' => true])
            ->with('type')->orderByRaw('due_at asc nulls last')->limit(max(1, min(50, $limit)));

        return array_values($q->get()->map(fn (Job $j): JobRef => $this->ref($j))->all());
    }

    public function forClient(string $clientId, int $limit = 30): array
    {
        $q = $this->query->build(['client' => $clientId, 'archived' => false])->with('type')
            ->orderByRaw("status_category in ('open','active') desc")->latest('last_activity_at')->limit(max(1, min(100, $limit)));

        return array_values($q->get()->map(fn (Job $j): JobRef => $this->ref($j))->all());
    }

    public function clientMatters(string $clientId, int $limit = 20): array
    {
        $jobs = Job::query()->with('type')->where('client_id', $clientId)->whereNull('archived_at')->whereIn('status_category', ['open', 'active'])
            ->latest('last_activity_at')->limit(max(1, min(50, $limit)))->get();
        $next = [];
        foreach (KeyDate::query()->whereIn('job_id', $jobs->pluck('id'))->whereNull('done_at')->where('due_on', '>=', Carbon::today()->toDateString())->orderBy('due_on')->get() as $d) {
            $next[$d->job_id] ??= ['label' => $d->label, 'due_on' => $d->due_on->toDateString()];
        }

        return array_values($jobs->map(fn (Job $j): array => ['reference' => $j->reference, 'title' => $j->title, 'status' => $this->ref($j)->statusName, 'next_date' => $next[$j->id] ?? null])->all());
    }

    public function search(string $term, int $limit = 8, ?string $companyId = null): array
    {
        $q = $this->query->build(['q' => $term, 'company_id' => $companyId])->with('type')
            ->orderByRaw("status_category in ('open','active') desc")->latest('last_activity_at')->limit(max(1, min(25, $limit)));

        return array_values($q->get()->map(fn (Job $j): JobRef => $this->ref($j))->all());
    }

    public function addTaskForWorkflow(string $jobId, string $title, ?string $ownerId, ?\DateTimeInterface $dueAt, string $sourceModule, string $sourceId): string
    {
        $job = Job::query()->findOrFail($jobId);
        if ($ownerId !== null && ! $this->people->isAssignable($ownerId, $job->company_id)) {
            $ownerId = null; // the person left the company: the task waits for someone
        }

        return $this->tasks->add($job, mb_substr($title, 0, 200), $ownerId, $dueAt, ['source_module' => $sourceModule, 'source_id' => $sourceId], checkAccess: false)->id;
    }

    public function createForWorkflow(string $companyId, string $title, ?string $description, ?string $ownerId, ?\DateTimeInterface $dueAt, string $sourceModule, string $sourceId, string $sourceLabel, string $priority = 'normal'): JobRef
    {
        $job = $this->jobs->create($companyId, new JobInput(
            title: mb_substr($title, 0, 200),
            description: $description,
            priority: $priority,
            ownerSet: true,
            ownerId: $ownerId,
            dueAt: $dueAt !== null ? Carbon::instance($dueAt) : null,
        ), system: true, source: ['source_module' => $sourceModule, 'source_id' => $sourceId, 'source_label' => $sourceLabel]);

        return $this->ref($job->refresh());
    }

    public function openCounts(array $userIds, string $companyId): array
    {
        $counts = array_fill_keys($userIds, 0);
        if ($userIds === []) {
            return $counts;
        }
        foreach (Job::query()->where('company_id', $companyId)->whereIn('owner_id', $userIds)->whereIn('status_category', ['open', 'active'])->whereNull('archived_at')
            ->toBase()->selectRaw('owner_id, count(*) as n')->groupBy('owner_id')->get() as $row) {
            $counts[(string) $row->owner_id] = (int) $row->n;
        }

        return $counts;
    }

    public function vocabulary(string $companyId): array
    {
        $type = $this->types->defaultFor($companyId);

        return [
            'statuses' => $type->statuses,
            'fields' => array_values(array_map(fn (array $f): array => ['key' => $f['key'], 'label' => $f['label'], 'type' => $f['type']], $type->fields)),
        ];
    }

    public function handOver(string $jobId, string $ownerId): ?JobRef
    {
        $job = Job::query()->with('type')->find($jobId);

        return $job === null ? null : $this->ref($this->jobs->handOver($job, $ownerId));
    }

    public function brief(string $jobId): ?JobBrief
    {
        $job = Job::query()->with('type')->find($jobId);
        if ($job === null) {
            return null;
        }
        $comment = JobComment::query()->where('job_id', $job->id)->whereNull('deleted_at')->latest()->value('body');
        $status = $job->type?->status($job->status);
        $source = $job->getAttribute('source_label');

        return new JobBrief(
            $job->id, $job->company_id, $job->reference, $job->title, (string) ($job->type->key ?? 'job'), $job->status,
            (string) ($status['name'] ?? $job->status), $job->status_category, $job->priority, $job->owner_id,
            $job->created_at?->toIso8601String() ?? now()->toIso8601String(), $job->last_activity_at?->toIso8601String(),
            is_string($comment) ? mb_strimwidth(trim($comment), 0, 160, '…') : null,
            is_string($source) && $source !== '' ? $source : null,
            CustomFields::forRules($job->type->fields ?? [], $job->custom_fields),
            $job->source_module,
        );
    }

    public function openInCompanies(array $companyIds): array
    {
        $counts = array_fill_keys($companyIds, 0);
        if ($companyIds === []) {
            return $counts;
        }
        foreach (Job::query()->whereIn('company_id', $companyIds)->whereIn('status_category', ['open', 'active'])->whereNull('archived_at')
            ->toBase()->selectRaw('company_id, count(*) as n')->groupBy('company_id')->get() as $row) {
            $counts[(string) $row->company_id] = (int) $row->n;
        }

        return $counts;
    }

    public function link(string $fromJobId, string $toJobId): void
    {
        $this->between->link($fromJobId, $toJobId);
    }

    public function defineJobType(string $companyId, string $key, string $name, ?array $statuses, array $fields): string
    {
        $this->access->assert(Permissions::TYPE_MANAGE, $companyId, 'You can’t change job types in this company.');
        $statuses ??= JobTypes::STARTER['statuses'];
        $existing = JobType::query()->where('company_id', $companyId)->where('key', $key)->first();
        $default = in_array('to-do', array_column($statuses, 'key'), true) ? 'to-do' : $statuses[0]['key'];

        return $this->types->save($existing, $companyId, $key, $name, $statuses, $existing->default_status ?? $default, $fields)->id;
    }

    private function ref(Job $job): JobRef
    {
        $status = $job->type?->status($job->status);

        return new JobRef($job->id, $job->company_id, $job->reference, $job->title, $status['name'] ?? $job->status, $job->status_category,
            $job->due_at?->toIso8601String(), $job->owner_id, $job->last_activity_at?->toIso8601String(), $job->client_id, $job->parent_id, $job->status, $job->priority);
    }

    public function checklists(string $companyId): array
    {
        return array_values(TaskTemplate::query()->where('company_id', $companyId)->orderBy('name')->get()
            ->map(fn (TaskTemplate $t): array => ['id' => $t->id, 'name' => $t->name, 'tasks' => count($t->tasks)])->all());
    }

    public function applyChecklist(string $jobId, string $checklistId, ?\DateTimeInterface $from, ?string $ownerId, ?string $subjectId = null): int
    {
        $job = Job::query()->findOrFail($jobId);
        $template = TaskTemplate::query()->where('company_id', $job->company_id)->find($checklistId)
            ?? throw new ProblemException(422, 'validation', 'Some details need fixing', 'That checklist isn’t in this company.',
                ['errors' => ['checklist_id' => ['That checklist isn’t in this company.']]]);
        $ok = fn (?string $id): ?string => $id !== null && $this->people->isAssignable($id, $job->company_id) ? $id : null;
        $owner = $ok($ownerId);
        $subject = $ok($subjectId);
        $base = Carbon::instance($from ?? now());
        $added = 0;
        foreach ($template->tasks as $task) {
            $who = (string) ($task['who'] ?? 'owner');
            $forSubject = $who === 'person' && $subject === null;
            $assignee = match (true) {
                $who === 'person' => $subject ?? $owner,
                str_starts_with($who, 'user:') => $ok(substr($who, 5)) ?? $owner,
                default => $owner,
            };
            $due = isset($task['due_days']) ? $base->copy()->addDays((int) $task['due_days'])->setTime(17, 0) : null;
            $made = $this->tasks->add($job, (string) $task['title'], $assignee, $due, ['source_module' => 'work', 'source_id' => $template->id], checkAccess: false);
            if ($forSubject) {
                $made->forceFill(['for_subject' => true])->save();
            }
            $added++;
        }

        return $added;
    }

    public function assignSubjectTasks(string $jobId, string $userId): int
    {
        $job = Job::query()->find($jobId);
        if (! $job instanceof Job || ! $this->people->isAssignable($userId, $job->company_id)) {
            return 0;
        }
        $moved = 0;
        foreach (JobTask::query()->where('job_id', $jobId)->where('for_subject', true)->whereNull('done_at')->get() as $task) {
            $task->forceFill(['owner_id' => $userId, 'for_subject' => false])->save();
            JobWatcher::query()->firstOrCreate(['job_id' => $jobId, 'user_id' => $userId], ['company_id' => $job->company_id]);
            $moved++;
        }

        return $moved;
    }

    public function addClientFile(string $jobId, UploadedFile $file): string
    {
        $job = Job::query()->findOrFail($jobId);

        return $this->attachments->addFromClient($job, $file)->id;
    }

    public function fileLinks(array $ids, ?string $clientJobId = null): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (JobAttachment::query()->whereIn('id', $ids)->whereNull('deleted_at')->with('job')->get() as $a) {
            $allowed = $clientJobId !== null
                ? $a->job_id === $clientJobId && $a->visibility === 'everyone'
                : $a->job instanceof Job && $this->access->canView($a->job) && ($a->visibility === 'everyone' || $this->access->seesInternal($a->company_id));
            if ($allowed) {
                $out[$a->id] = ['name' => $a->name, 'url' => $this->attachments->link($a), 'image' => str_starts_with($a->mime, 'image/')];
            }
        }

        return $out;
    }

    public function taskProgress(array $jobIds): array
    {
        if ($jobIds === []) {
            return [];
        }
        $out = [];
        $now = now();
        foreach (JobTask::query()->whereIn('job_id', $jobIds)->get(['job_id', 'done_at', 'due_at']) as $t) {
            $row = $out[$t->job_id] ?? ['done' => 0, 'total' => 0, 'overdue' => 0];
            $row['total']++;
            if ($t->done_at !== null) {
                $row['done']++;
            } elseif ($t->due_at !== null && $t->due_at->lt($now)) {
                $row['overdue']++;
            }
            $out[$t->job_id] = $row;
        }

        return $out;
    }

    public function coverWhileAway(string $companyId, string $fromUserId, string $toUserId, string $fromDate, string $toDate): int
    {
        if (! $this->people->isAssignable($toUserId, $companyId)) {
            return 0;
        }
        $moved = 0;
        $tasks = JobTask::query()->where('company_id', $companyId)->where('owner_id', $fromUserId)->whereNull('done_at')
            ->whereBetween('due_at', [Carbon::parse($fromDate)->startOfDay(), Carbon::parse($toDate)->endOfDay()])->get();
        foreach ($tasks as $task) {
            $task->forceFill(['owner_id' => $toUserId])->save();
            JobWatcher::query()->firstOrCreate(['job_id' => $task->job_id, 'user_id' => $toUserId], ['company_id' => $companyId]);
            $moved++;
        }
        foreach (Job::query()->where('company_id', $companyId)->where('owner_id', $fromUserId)->whereNull('closed_at')->limit(200)->pluck('id') as $jobId) {
            JobWatcher::query()->firstOrCreate(['job_id' => (string) $jobId, 'user_id' => $toUserId], ['company_id' => $companyId]);
        }

        return $moved;
    }
}
