<?php

declare(strict_types=1);

namespace App\Modules\Work\Contracts;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;

/**
 * Jobs, as other modules may use them (published interface). Every call runs
 * as the signed-in person and applies the same permissions as the Jobs pages.
 */
interface Jobs
{
    /**
     * Creates a job that links back to where it came from, e.g.
     * source "inbox" + the conversation id + its subject.
     *
     * @throws AuthorizationException when the person can't create jobs there
     */
    public function createFromSource(string $companyId, string $title, ?string $description, string $sourceModule, string $sourceId, string $sourceLabel, ?string $ownerId = null, ?string $clientId = null): JobRef;

    /**
     * A client's jobs the signed-in person may see, open ones first (Sprint 21B).
     *
     * @return list<JobRef>
     */
    public function forClient(string $clientId, int $limit = 30): array;

    /**
     * What a client may see of their open work on their own page, without
     * signing in (Sprint 27A): reference, title, status and the next key date.
     * Internal notes, people and money are never included.
     *
     * @return list<array{reference: string, title: string, status: string, next_date: array{label: string, due_on: string}|null}>
     */
    public function clientMatters(string $clientId, int $limit = 20): array;

    /** The job, if it exists and the signed-in person may see it. */
    public function find(string $jobId): ?JobRef;

    /**
     * The jobs inside a project (Sprint 24A), not archived.
     *
     * @return list<string>
     */
    public function childIds(string $jobId): array;

    /**
     * The jobs the signed-in person may see, from these ids, in one query,
     * keyed by job id (others are left out).
     *
     * @param  list<string>  $jobIds
     * @return array<string, JobRef>
     */
    public function findMany(array $jobIds): array;

    /**
     * Open jobs with a deadline in this period: the signed-in person's own
     * (`$ownerId` = them) or, with null, every job they can see.
     *
     * @return list<JobRef>
     */
    public function deadlines(\DateTimeInterface $from, \DateTimeInterface $to, ?string $ownerId): array;

    /**
     * A person's own open jobs with a deadline in this period, without a
     * signed-in person (for calendar sync running in the background).
     *
     * @return list<JobRef>
     */
    public function deadlinesOwnedBy(string $userId, \DateTimeInterface $from, \DateTimeInterface $to): array;

    /**
     * Counts for dashboards over the jobs the signed-in person can see.
     * Filters: company_id (string), owner_id (string).
     *
     * @param  array{company_id?: string|null, owner_id?: string|null}  $filters
     */
    public function stats(array $filters = []): JobStats;

    /**
     * Jobs started and finished per day for the last `$days` days (South
     * African dates), for dashboard charts. Same filters as stats().
     *
     * @param  array{company_id?: string|null, owner_id?: string|null}  $filters
     * @return list<array{date: string, created: int, done: int}>
     */
    public function trend(array $filters = [], int $days = 14): array;

    /**
     * Jobs the signed-in person can see, for dashboard lists: `due` = overdue|today|week,
     * `owner_id`, `company_id`, `unassigned` (bool). Soonest due first.
     *
     * @param  array{due?: string|null, owner_id?: string|null, company_id?: string|null, unassigned?: bool}  $filters
     * @return list<JobRef>
     */
    public function list(array $filters, int $limit = 10): array;

    /**
     * Search by reference or title among jobs the signed-in person can see.
     *
     * @return list<JobRef>
     */
    public function search(string $term, int $limit = 8, ?string $companyId = null): array;

    /**
     * Creates a job for a published workflow (no person's permission checks; no creator).
     * The workflow module is responsible for only doing what its publisher allowed.
     */
    public function createForWorkflow(string $companyId, string $title, ?string $description, ?string $ownerId, ?\DateTimeInterface $dueAt, string $sourceModule, string $sourceId, string $sourceLabel, string $priority = 'normal'): JobRef;

    /**
     * Adds a task to a job's checklist for a published workflow (no person's
     * permission checks). Returns the task id; JobTaskDone fires when it's ticked off.
     */
    public function addTaskForWorkflow(string $jobId, string $title, ?string $ownerId, ?\DateTimeInterface $dueAt, string $sourceModule, string $sourceId): string;

    /**
     * Open jobs per person in a company (no person's access checks), to give work to the least busy.
     *
     * @param  list<string>  $userIds
     * @return array<string, int>
     */
    public function openCounts(array $userIds, string $companyId): array;

    /**
     * The words a company's jobs use: statuses and custom fields of its default job type
     * (for drafting workflows; no personal data).
     *
     * @return array{statuses: list<array{key: string, name: string, category: string}>, fields: list<array{key: string, label: string, type: string}>}
     */
    public function vocabulary(string $companyId): array;

    /** Gives a job to someone, for a published workflow (they must work in the company). */
    public function handOver(string $jobId, string $ownerId): ?JobRef;

    /** Type, priority and latest news of a job, for time targets and summaries (no person's access checks). */
    public function brief(string $jobId): ?JobBrief;

    /**
     * Adds a line to a job's history (e.g. "email received") without a person
     * being signed in. Unknown jobs are ignored.
     *
     * @param  array<string, mixed>  $data
     */
    public function note(string $jobId, string $type, array $data = [], bool $internal = true): void;

    /**
     * How many open jobs each company has (for sharing work between companies).
     *
     * @param  list<string>  $companyIds
     * @return array<string, int> company id => open jobs
     */
    public function openInCompanies(array $companyIds): array;

    /** Links two jobs (e.g. the jobs made from one request that needed two companies). */
    public function link(string $fromJobId, string $toJobId): void;

    /**
     * Creates (or updates, by key) a job type for a company, e.g. from an industry
     * pack. The signed-in person must be allowed to manage job types there.
     *
     * @param  list<array{key: string, name: string, category: string}>|null  $statuses  null = the starter statuses
     * @param  list<array<string, mixed>>  $fields
     */
    public function defineJobType(string $companyId, string $key, string $name, ?array $statuses, array $fields): string;

    /**
     * A job type for a module's own kind of work, made once per company (Sprint 25A: support tickets). Returns its id.
     *
     * @param  list<array{key: string, name: string, category: string}>  $statuses
     */
    public function ensureType(string $companyId, string $key, string $name, array $statuses, string $defaultStatus): string;

    /**
     * Creates a job of a type (by key; null = the company's default type) for another module. `system` skips
     * the signed-in person's permission check (e.g. a ticket from the client portal). A null owner leaves it unassigned.
     */
    public function createJob(string $companyId, ?string $typeKey, string $title, ?string $description, string $priority, ?string $clientId, ?string $ownerId,
        string $sourceModule, string $sourceId, string $sourceLabel, bool $system = false): JobRef;

    /** Moves a job to one of its type's statuses; `system` for changes the platform makes. */
    public function setStatus(string $jobId, string $status, bool $system = false): void;

    /** Moves a job to its type's first "done" status (Sprint 42A: the last field visit is done). False if it has none or is already closed. */
    public function complete(string $jobId, bool $system = false): bool;

    /** Shows two jobs as the same request on each other's page. */
    public function linkSameRequest(string $fromJobId, string $toJobId): void;

    /**
     * Jobs of a type key in a company (for boards), open ones first, newest first.
     *
     * @return list<string> job ids
     */
    public function idsOfType(string $companyId, string $typeKey, bool $openOnly, int $limit = 300): array;

    /**
     * Jobs by id without the signed-in person's visibility check, for work the platform does on its own or for
     * people outside (a client following their ticket). Callers must already know these jobs belong to them.
     *
     * @param  list<string>  $jobIds
     * @return array<string, JobRef>
     */
    public function findForPlatform(array $jobIds): array;

    /**
     * The company's reusable checklists (Sprint 20G), for other modules to offer (Sprint 25D: onboarding).
     *
     * @return list<array{id: string, name: string, tasks: int}>
     */
    public function checklists(string $companyId): array;

    /**
     * Adds a checklist's tasks to a job, each due its days after `from` (now when null; negative days fall before).
     * Each task goes to its "who" (Sprint 26-0): the owner (`ownerId`), the person it's about (`subjectId`; until they
     * have an account it stays with the owner, marked, see assignSubjectTasks), or a named person in the company.
     * Returns how many tasks were added.
     */
    public function applyChecklist(string $jobId, string $checklistId, ?\DateTimeInterface $from, ?string $ownerId, ?string $subjectId = null): int;

    /** The person a checklist is about now has an account: their open marked tasks move to them. Returns how many moved. */
    public function assignSubjectTasks(string $jobId, string $userId): int;

    /**
     * A photo a client attached (Sprint 26-0): stored on the job as a file everyone on the job can see.
     * Images only (JPEG, PNG, WebP, HEIC), up to 8 MB. Returns the file's id.
     */
    public function addClientFile(string $jobId, UploadedFile $file): string;

    /**
     * Short-lived links to files on jobs, for people who can see the job. With `clientJobId` (the caller has checked
     * the client owns that job's request) only that job's files everyone may see are linked, without a signed-in person.
     *
     * @param  list<string>  $ids
     * @return array<string, array{name: string, url: string, image: bool}>
     */
    public function fileLinks(array $ids, ?string $clientJobId = null): array;

    /**
     * Task progress for these jobs (unknown ids left out).
     *
     * @param  list<string>  $jobIds
     * @return array<string, array{done: int, total: int, overdue: int}>
     */
    public function taskProgress(array $jobIds): array;

    /**
     * Someone is away (Sprint 26B): their open tasks due between two dates go to the person covering, who also
     * follows their open jobs. Returns how many tasks moved.
     */
    public function coverWhileAway(string $companyId, string $fromUserId, string $toUserId, string $fromDate, string $toDate): int;
}
