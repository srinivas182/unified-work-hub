<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Data\JobInput;
use App\Modules\Work\Events\JobTransferred;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobActivity;
use App\Modules\Work\Models\JobAttachment;
use App\Modules\Work\Models\JobComment;
use App\Modules\Work\Models\JobLink;
use App\Modules\Work\Models\JobType;
use App\Modules\Work\Models\JobWatcher;
use App\Modules\Work\Notifications\WorkOrderUpdate;
use App\Modules\Work\Permissions;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Work between the companies of a group (Sprint 16, ADR-0031):
 * linked jobs from one request, work orders from one company to another,
 * and moving a job to another company with its full history.
 *
 * Each company's jobs stay private to it. Across a link, each side sees
 * only the other job's number, title, company, status, owner and due date.
 */
final readonly class WorkBetweenCompanies
{
    public function __construct(
        private JobAccess $access,
        private JobService $jobs,
        private JobTypes $types,
        private JobHistory $history,
        private JobLinks $urls,
        private People $people,
        private Organisations $organisations,
        private TenantContextManager $tenancy,
        private AuditTrail $audit,
    ) {}

    /**
     * The jobs linked to this one, as far as this side may see them.
     *
     * @return list<array{id: string, kind: string, direction: string, reference: string, title: string, company_id: string, company: string|null, status: string, status_category: string, owner: string|null, due_at: string|null, closed_at: string|null, url: string|null}>
     */
    public function links(Job $job): array
    {
        $this->access->assertView($job);
        $rows = JobLink::query()->where('from_job_id', $job->id)->orWhere('to_job_id', $job->id)->orderBy('created_at')->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $otherIds = $rows->map(fn (JobLink $l): string => $l->from_job_id === $job->id ? $l->to_job_id : $l->from_job_id)->all();
        $others = $this->acrossGroup(fn () => Job::query()->whereIn('id', $otherIds)->get()->keyBy('id'));
        $companies = $this->organisations->companyNames();
        $owners = $this->people->names(array_values(array_filter($others->pluck('owner_id')->all())));

        $out = [];
        foreach ($rows as $link) {
            $outgoing = $link->from_job_id === $job->id;
            $other = $others->get($outgoing ? $link->to_job_id : $link->from_job_id);
            if (! $other instanceof Job) {
                continue;
            }
            $type = $this->acrossGroup(fn (): ?JobType => JobType::query()->find($other->job_type_id));
            $out[] = [
                'id' => $link->id,
                'kind' => $link->kind,
                'direction' => $outgoing ? 'out' : 'in',
                'reference' => $other->reference,
                'title' => $other->title,
                'company_id' => $other->company_id,
                'company' => $companies[$other->company_id] ?? null,
                'status' => $type?->status($other->status)['name'] ?? $other->status,
                'status_category' => $other->status_category,
                'owner' => $other->owner_id !== null ? ($owners[$other->owner_id] ?? null) : null,
                'due_at' => $other->due_at?->toIso8601String(),
                'closed_at' => $other->closed_at?->toIso8601String(),
                // Only a link the person can open.
                'url' => $this->access->can(Permissions::JOB_VIEW, $other->company_id) ? '/jobs/'.$other->id : null,
            ];
        }

        return $out;
    }

    /** Links two jobs made from one request (or any two jobs), once. */
    public function link(string $fromJobId, string $toJobId, string $kind = JobLink::SPLIT): void
    {
        $this->acrossGroup(function () use ($fromJobId, $toJobId, $kind): void {
            $from = Job::query()->find($fromJobId);
            $to = Job::query()->find($toJobId);
            if ($from === null || $to === null || $from->id === $to->id) {
                return;
            }
            JobLink::query()->firstOrCreate(
                ['from_job_id' => $from->id, 'to_job_id' => $to->id],
                ['kind' => $kind, 'from_company_id' => $from->company_id, 'to_company_id' => $to->company_id, 'created_by' => $this->access->userIdOrNull()],
            );
        });
    }

    /**
     * Asks another company in the group to do part of the work. The new job
     * is theirs; the people who asked see its progress from their own job.
     */
    public function order(Job $job, string $companyId, string $title, ?string $details, ?Carbon $dueAt, string $priority): Job
    {
        $this->access->assertView($job);
        $this->access->assert(Permissions::JOB_ORDER, $job->company_id, 'You can’t send work orders from this company.');
        $companies = $this->organisations->companyNames();
        if ($companyId === $job->company_id || ! isset($companies[$companyId])) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose another company in your group.', ['errors' => ['company_id' => ['Choose another company in your group.']]]);
        }
        $fromName = $companies[$job->company_id] ?? 'another company';

        $created = $this->acrossGroup(fn (): Job => DB::transaction(function () use ($job, $companyId, $title, $details, $dueAt, $priority, $fromName): Job {
            $order = $this->jobs->create($companyId, new JobInput(
                title: mb_substr($title, 0, 200),
                description: $details,
                priority: $priority,
                ownerSet: true,
                ownerId: null,
                dueAt: $dueAt,
            ), system: true, source: ['source_module' => 'work', 'source_id' => $job->id, 'source_label' => "Work order from {$fromName} ({$job->reference})"]);
            JobLink::query()->create(['kind' => JobLink::WORK_ORDER, 'from_job_id' => $job->id, 'from_company_id' => $job->company_id, 'to_job_id' => $order->id, 'to_company_id' => $companyId, 'created_by' => $this->access->userIdOrNull()]);

            return $order;
        }));

        $this->history->add($job, 'work_order_sent', ['reference' => $created->reference, 'company' => $companies[$companyId]]);
        $this->audit->record('work.job.work_order_sent', 'job', $job->id, $job->company_id, ['after' => ['to' => $created->reference, 'company_id' => $companyId]]);
        $this->tellTeam($companyId, $created, "New work order from {$fromName}", "{$fromName} asked for: {$created->title}");

        return $created;
    }

    /**
     * Moves a job to another company of the group, with its conversation,
     * files and history. It gets a number in the new company's series; the
     * old number is kept in its history.
     */
    public function transfer(Job $job, string $companyId, ?string $ownerId, string $reason): Job
    {
        $this->access->assertView($job);
        $this->access->assert(Permissions::JOB_TRANSFER, $job->company_id, 'You can’t move jobs out of this company.');
        $companies = $this->organisations->companyNames();
        if ($companyId === $job->company_id || ! isset($companies[$companyId])) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose another company in your group.', ['errors' => ['company_id' => ['Choose another company in your group.']]]);
        }
        if ($ownerId !== null && ! $this->people->isAssignable($ownerId, $companyId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose someone who works in that company.', ['errors' => ['owner_id' => ['Choose someone who works in that company.']]]);
        }
        $from = $job->company_id;

        $moved = $this->acrossGroup(fn (): Job => DB::transaction(function () use ($job, $companyId, $ownerId, $reason, $from, $companies): Job {
            $type = $this->types->defaultFor($companyId);
            $status = $type->status($job->status) ?? $type->status($type->default_status) ?? throw new \LogicException('Bad default status.');
            // A number in the new company's series; the old one stays in the history.
            $oldReference = $job->reference;
            [$number, $prefix] = $this->jobs->nextNumber($companyId);
            $job->forceFill([
                'company_id' => $companyId,
                'number' => $number,
                'reference' => "{$prefix}-{$number}",
                'job_type_id' => $type->id,
                'status' => $status['key'],
                'status_category' => $status['category'],
                'owner_id' => $ownerId,
            ])->save();
            foreach ([JobComment::class, JobActivity::class, JobAttachment::class] as $model) {
                $model::query()->where('job_id', $job->id)->update(['company_id' => $companyId]);
            }
            // People who don't work in the new company stop watching; the new owner starts.
            JobWatcher::query()->where('job_id', $job->id)->get()->each(function (JobWatcher $w) use ($companyId): void {
                $this->people->isAssignable($w->user_id, $companyId) ? $w->forceFill(['company_id' => $companyId])->save() : $w->delete();
            });
            if ($ownerId !== null) {
                JobWatcher::query()->firstOrCreate(['job_id' => $job->id, 'user_id' => $ownerId], ['company_id' => $companyId]);
            }
            JobLink::query()->where('from_job_id', $job->id)->update(['from_company_id' => $companyId]);
            JobLink::query()->where('to_job_id', $job->id)->update(['to_company_id' => $companyId]);
            $this->history->add($job, 'transferred', ['from' => $companies[$from] ?? null, 'to' => $companies[$companyId], 'reason' => $reason, 'was' => $oldReference]);
            $this->audit->record('work.job.transferred', 'job', $job->id, $from, ['before' => ['company_id' => $from, 'reference' => $oldReference], 'after' => ['company_id' => $companyId, 'reference' => $job->reference, 'reason' => $reason]]);
            JobTransferred::dispatch($job->group_id, $job->id, $from, $companyId);

            return $job;
        }));

        $fromName = $companies[$from] ?? 'another company';
        if ($ownerId !== null) {
            $this->people->notify([$ownerId], new WorkOrderUpdate("{$moved->reference} moved to you", "{$fromName} moved {$moved->reference} “{$moved->title}” to you. Why: {$reason}", $this->urls->job($companyId, $moved->id)));
        } else {
            $this->tellTeam($companyId, $moved, "{$moved->reference} moved to your company", "{$fromName} moved “{$moved->title}” to you. Why: {$reason}");
        }

        return $moved;
    }

    /** When a work order is done, the job that asked for it hears about it. */
    public function workOrderClosed(string $jobId, string $category): void
    {
        $this->acrossGroup(function () use ($jobId, $category): void {
            $order = Job::query()->find($jobId);
            if ($order === null) {
                return;
            }
            $companies = $this->organisations->companyNames();
            foreach (JobLink::query()->where('to_job_id', $jobId)->where('kind', JobLink::WORK_ORDER)->get() as $link) {
                $asked = Job::query()->find($link->from_job_id);
                if ($asked === null) {
                    continue;
                }
                $done = $category === 'done';
                $this->history->add($asked, $done ? 'work_order_done' : 'work_order_cancelled', ['reference' => $order->reference, 'company' => $companies[$order->company_id] ?? null]);
                if ($asked->owner_id !== null) {
                    $by = $companies[$order->company_id] ?? 'The other company';
                    $this->people->notify([$asked->owner_id], new WorkOrderUpdate(
                        ($done ? 'Work order done: ' : 'Work order cancelled: ').$order->reference,
                        "{$by} ".($done ? 'finished' : 'cancelled')." the work order for {$asked->reference} “{$asked->title}”.",
                        $this->urls->job($asked->company_id, $asked->id),
                    ));
                }
            }
        });
    }

    /** Tells a company's supervisors and owners about new work that has no owner yet. */
    private function tellTeam(string $companyId, Job $job, string $subject, string $line): void
    {
        $people = array_values(array_unique([
            ...$this->people->withRole('supervisor', $companyId),
            ...$this->people->withRole('company_owner', $companyId),
        ]));
        if ($people !== []) {
            $this->people->notify($people, new WorkOrderUpdate($subject, $line, $this->urls->job($companyId, $job->id)));
        }
    }

    /**
     * Runs with every company of the group in scope: needed to write into
     * another company and to read the other side of a link. Callers check
     * permissions first and expose only the fields listed above.
     *
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    private function acrossGroup(\Closure $callback): mixed
    {
        $current = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $all = $this->organisations->companyIds();

        return $this->tenancy->run(new TenantContext($current->groupId, $all, $current->userId), $callback);
    }
}
