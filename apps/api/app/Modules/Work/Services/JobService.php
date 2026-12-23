<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Data\JobInput;
use App\Modules\Work\Events\JobAssigned;
use App\Modules\Work\Events\JobClosed;
use App\Modules\Work\Events\JobCreated;
use App\Modules\Work\Events\JobPriorityChanged;
use App\Modules\Work\Events\JobStatusChanged;
use App\Modules\Work\Models\Counter;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobWatcher;
use App\Modules\Work\Notifications\JobAssignedToYou;
use App\Modules\Work\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Creating and changing jobs. Every change is a line in the job's history,
 * important ones are in the audit log, and state changes emit domain events.
 */
final readonly class JobService
{
    public function __construct(
        private JobAccess $access,
        private JobTypes $types,
        private JobHistory $history,
        private People $people,
        private Organisations $organisations,
        private JobLinks $links,
        private AuditTrail $audit,
        private ClientDirectory $clients,
    ) {}

    /**
     * @param  bool  $system  created by an automation (a published workflow), not a person:
     *                        no personal permission checks, no creator, nobody watching by default
     */
    /** @param array{source_module: string, source_id: string, source_label: string}|null $source */
    public function create(string $companyId, JobInput $input, bool $system = false, ?array $source = null): Job
    {
        if (! $system) {
            $this->access->assert(Permissions::JOB_CREATE, $companyId, 'You can’t create jobs in this company.');
        }
        $type = $input->jobTypeId !== null ? $this->types->find($input->jobTypeId, $companyId) : $this->types->defaultFor($companyId);
        $me = $system ? null : $this->access->userId();
        $owner = $input->ownerSet ? $input->ownerId : $me;
        if (! $system && $owner !== null && $owner !== $me) {
            $this->access->assert(Permissions::JOB_ASSIGN, $companyId, 'You can’t give jobs to other people.');
        }
        $this->assertAssignable($owner, $companyId);
        $status = $type->status($type->default_status) ?? throw new \LogicException('Bad default status.');
        $custom = CustomFields::clean($type->fields, $input->customFields ?? [], [], creating: true);
        $this->assertClient($input->clientId);

        $job = DB::transaction(function () use ($companyId, $input, $type, $owner, $me, $status, $source, $custom): Job {
            [$number, $prefix] = $this->nextNumber($companyId);
            $job = Job::create([
                'company_id' => $companyId,
                'job_type_id' => $type->id,
                'number' => $number,
                'reference' => "{$prefix}-{$number}",
                'title' => $input->title ?? '',
                'description' => $input->description,
                'status' => $status['key'],
                'status_category' => $status['category'],
                'priority' => $input->priority ?? 'normal',
                'owner_id' => $owner,
                'created_by' => $me,
                'starts_at' => $input->startsAt,
                'due_at' => $input->dueAt,
                'last_activity_at' => now(),
                'custom_fields' => $custom,
                'client_id' => $input->clientId,
            ]);
            if ($source !== null) {
                // Set before JobCreated goes out, so listeners know where the job came from.
                $job->forceFill(['source_module' => $source['source_module'], 'source_id' => $source['source_id'], 'source_label' => mb_substr($source['source_label'], 0, 300)])->save();
            }
            foreach (array_unique(array_filter([$me, $owner])) as $watcher) {
                JobWatcher::create(['company_id' => $companyId, 'job_id' => $job->id, 'user_id' => $watcher]);
            }
            $this->history->add($job, 'created', ['title' => $job->title, 'status' => $status['name']]);
            $this->audit->record('work.job.created', 'job', $job->id, $companyId, ['after' => ['reference' => $job->reference, 'title' => $job->title]]);
            JobCreated::dispatch($job->group_id, $companyId, $job->id, $owner);

            return $job;
        });

        if ($owner !== null && $owner !== $me) {
            $this->notifyAssigned($job);
        }

        return $job;
    }

    /** Changes title, description, priority, dates, status or owner (only the fields given). */
    /** `system`: a change made by the platform for another module (e.g. a ticket marked fixed when its job is done). */
    public function update(Job $job, JobInput $input, bool $system = false): Job
    {
        if (! $system) {
            $this->access->assertUpdate($job);
        }
        if ($input->ownerSet && $input->ownerId !== $job->owner_id) {
            $this->access->assert(Permissions::JOB_ASSIGN, $job->company_id, 'You can’t give jobs to other people.');
            $this->assertAssignable($input->ownerId, $job->company_id);
        }
        $guest = ! $system && $this->access->isGuestIn($job->company_id);
        if ($input->clientSet) {
            $this->assertClient($input->clientId);
        }
        if ($guest && ($input->title !== null || $input->description !== null || $input->priority !== null || $input->ownerSet || $input->jobTypeId !== null || $input->clientSet)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Guests can only update the status and dates of jobs shared with them.');
        }

        $previousOwner = $job->owner_id;
        $statusChange = null;

        DB::transaction(function () use ($job, $input, &$statusChange): void {
            $changes = [];
            foreach (['title' => $input->title, 'description' => $input->description, 'priority' => $input->priority] as $field => $value) {
                if ($value !== null && $value !== $job->{$field}) {
                    $changes[$field] = ['from' => $job->{$field}, 'to' => $value];
                    $job->{$field} = $value;
                }
            }
            foreach (['starts_at' => [$input->startsSet, $input->startsAt], 'due_at' => [$input->dueSet, $input->dueAt]] as $field => [$set, $value]) {
                if ($set && $value?->toIso8601String() !== $job->{$field}?->toIso8601String()) {
                    $changes[$field] = ['from' => $job->{$field}?->toIso8601String(), 'to' => $value?->toIso8601String()];
                    $job->{$field} = $value;
                }
            }
            if ($input->customFields !== null) {
                $type = $job->type ?? throw new \LogicException('Job without a type.');
                $custom = CustomFields::clean($type->fields, $input->customFields, $job->custom_fields);
                if ($custom !== $job->custom_fields) {
                    $changes['custom_fields'] = ['from' => null, 'to' => null];
                    $job->custom_fields = $custom;
                }
            }
            if ($input->clientSet && $input->clientId !== $job->client_id) {
                $changes['client'] = ['from' => $job->client_id, 'to' => $input->clientId];
                $job->client_id = $input->clientId;
            }
            if ($input->ownerSet && $input->ownerId !== $job->owner_id) {
                $changes['owner'] = ['from' => $job->owner_id, 'to' => $input->ownerId];
                $job->owner_id = $input->ownerId;
                if ($input->ownerId !== null) {
                    JobWatcher::query()->firstOrCreate(['job_id' => $job->id, 'user_id' => $input->ownerId], ['company_id' => $job->company_id]);
                }
            }
            if ($input->status !== null && $input->status !== $job->status) {
                $type = $job->type ?? throw new \LogicException('Job without a type.');
                $status = $type->status($input->status) ?? throw new ProblemException(422, 'validation', 'Some details need fixing',
                    'Choose one of this job type’s statuses.', ['errors' => ['status' => ['Choose one of this job type’s statuses.']]]);
                $statusChange = ['from' => $job->status, 'to' => $status['key'], 'category' => $status['category'], 'name' => $status['name'], 'was_open' => $job->isOpen()];
                $job->status = $status['key'];
                $job->status_category = $status['category'];
                $job->closed_at = in_array($status['category'], ['done', 'cancelled'], true) ? ($job->closed_at ?? now()) : null;
            }
            if ($changes === [] && $statusChange === null) {
                return;
            }
            $job->save();

            if ($statusChange !== null) {
                $this->history->add($job, 'status', ['from' => $statusChange['from'], 'to' => $statusChange['name']]);
                JobStatusChanged::dispatch($job->group_id, $job->company_id, $job->id, $statusChange['from'], $statusChange['to'], $statusChange['category']);
                if ($statusChange['was_open'] && ! $job->isOpen()) {
                    JobClosed::dispatch($job->group_id, $job->company_id, $job->id, $statusChange['category']);
                }
            }
            if (isset($changes['owner'])) {
                $names = $this->people->names(array_values(array_filter([$changes['owner']['from'], $changes['owner']['to']])));
                $this->history->add($job, 'owner', ['to' => $names[$changes['owner']['to'] ?? ''] ?? null]);
                $this->audit->record('work.job.assigned', 'job', $job->id, $job->company_id, ['before' => ['owner_id' => $changes['owner']['from']], 'after' => ['owner_id' => $changes['owner']['to']]]);
                JobAssigned::dispatch($job->group_id, $job->company_id, $job->id, $changes['owner']['from'], $changes['owner']['to']);
                unset($changes['owner']);
            }
            if (isset($changes['priority'])) {
                JobPriorityChanged::dispatch($job->group_id, $job->company_id, $job->id, (string) $changes['priority']['from'], (string) $changes['priority']['to']);
            }
            if ($changes !== []) {
                $this->history->add($job, 'updated', ['fields' => array_keys($changes)]);
            }
        });

        if ($job->owner_id !== $previousOwner && $job->owner_id !== null && $job->owner_id !== $this->access->userIdOrNull()) {
            $this->notifyAssigned($job);
        }

        return $job->refresh();
    }

    public function archive(Job $job, bool $archived): Job
    {
        $this->access->assertView($job);
        $this->access->assert(Permissions::JOB_ARCHIVE, $job->company_id, 'You can’t archive jobs.');

        DB::transaction(function () use ($job, $archived): void {
            $job->forceFill(['archived_at' => $archived ? now() : null])->save();
            $this->history->add($job, $archived ? 'archived' : 'restored', [], 'internal');
            $this->audit->record($archived ? 'work.job.archived' : 'work.job.restored', 'job', $job->id, $job->company_id);
        });

        return $job;
    }

    public function watch(Job $job, bool $watching): void
    {
        $this->access->assertView($job);
        $me = $this->access->userId();
        $watching
            ? JobWatcher::query()->firstOrCreate(['job_id' => $job->id, 'user_id' => $me], ['company_id' => $job->company_id])
            : JobWatcher::query()->where('job_id', $job->id)->where('user_id', $me)->delete();
    }

    /**
     * The company's next job number and prefix, taken under a row lock
     * (also used when a job moves to another company).
     *
     * @return array{0: int, 1: string}
     */
    public function nextNumber(string $companyId): array
    {
        $counter = Counter::query()->lockForUpdate()->find($companyId);
        if ($counter === null) {
            // First job in this company: create the counter, letting a concurrent first job win the race.
            $group = $this->organisations->currentGroup() ?? throw new \LogicException('No group.');
            Counter::query()->getQuery()->insertOrIgnore([
                'company_id' => $companyId, 'group_id' => $group->id, 'prefix' => self::prefix($group->companies[$companyId] ?? 'Job'),
                'next_number' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $counter = Counter::query()->lockForUpdate()->findOrFail($companyId);
        }
        $number = $counter->next_number;
        $counter->forceFill(['next_number' => $number + 1])->save();

        return [$number, $counter->prefix];
    }

    /** "Ekasi iT Solutions" → "EKA"; letters only, 2–4 characters. */
    public static function prefix(string $companyName): string
    {
        $letters = strtoupper((string) preg_replace('/[^A-Za-z]/', '', $companyName));

        return strlen($letters) >= 2 ? substr($letters, 0, 3) : 'JOB';
    }

    /** Hands a job to someone (by an automation): history, event and the usual "it's yours" message. */
    public function handOver(Job $job, string $ownerId): Job
    {
        $this->assertAssignable($ownerId, $job->company_id);
        if ($job->owner_id === $ownerId) {
            return $job;
        }
        $from = $job->owner_id;
        DB::transaction(function () use ($job, $ownerId, $from): void {
            $job->forceFill(['owner_id' => $ownerId, 'last_activity_at' => now()])->save();
            JobWatcher::query()->firstOrCreate(['job_id' => $job->id, 'user_id' => $ownerId], ['company_id' => $job->company_id]);
            $names = $this->people->names([$ownerId]);
            $this->history->add($job, 'owner', ['to' => $names[$ownerId] ?? null, 'by_workflow' => true]);
            JobAssigned::dispatch($job->group_id, $job->company_id, $job->id, $from, $ownerId);
        });
        $this->notifyAssigned($job);

        return $job;
    }

    /** A job's client must be one of this workspace's clients. */
    private function assertClient(?string $clientId): void
    {
        if ($clientId !== null && ! $this->clients->exists($clientId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose one of your clients.', ['errors' => ['client_id' => ['Choose one of your clients.']]]);
        }
    }

    private function assertAssignable(?string $userId, string $companyId): void
    {
        if ($userId !== null && ! $this->people->isAssignable($userId, $companyId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose someone who works in this company.',
                ['errors' => ['owner_id' => ['Choose someone who works in this company.']]]);
        }
    }

    private function notifyAssigned(Job $job): void
    {
        if ($job->owner_id === null) {
            return;
        }
        $me = $this->access->userIdOrNull();
        $by = $me !== null ? ($this->people->names([$me])[$me] ?? 'Someone') : 'An automation';
        $this->people->notify([$job->owner_id], (new JobAssignedToYou($job->reference, $job->title, $by,
            $this->links->job($job->company_id, $job->id), $job->due_at?->setTimezone('Africa/Johannesburg')->format('j M Y, H:i'),
            $this->organisations->wording($job->company_id)['job.singular'] ?? 'job'))
            ->withBrand($this->organisations->mailBrand($job->company_id)));
    }
}
