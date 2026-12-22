<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobWatcher;
use App\Modules\Work\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees and changes which jobs (ADR-0022), on top of row-level security:
 * - "see all" companies: every job;
 * - "see own" companies: jobs they own, created or watch;
 * - guest companies: only jobs shared with them (enforced in the database).
 */
final readonly class JobAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    /** The signed-in person, or null when an automation (routing, a workflow) is acting. */
    public function userIdOrNull(): ?string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? null : (string) $id;
    }

    public function userId(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    /**
     * @param  Builder<Job>  $query
     * @return Builder<Job>
     */
    public function visible(Builder $query): Builder
    {
        $all = $this->access->companiesWhere(Permissions::JOB_VIEW);
        $own = array_values(array_diff($this->access->companiesWhere(Permissions::JOB_VIEW_OWN), $all));
        $guest = array_values(array_filter($own, fn (string $c): bool => $this->access->isGuestIn($c)));
        $ownOnly = array_values(array_diff($own, $guest));
        $me = $this->userId();

        return $query->where(function (Builder $q) use ($all, $guest, $ownOnly, $me): void {
            $q->whereIn('company_id', [...$all, ...$guest]) // guests: the database limits these to shared jobs
                ->orWhere(fn (Builder $o) => $o->whereIn('company_id', $ownOnly)->where(fn (Builder $m) => $m
                    ->where('owner_id', $me)->orWhere('created_by', $me)
                    ->orWhereIn('id', JobWatcher::query()->select('job_id')->where('user_id', $me))));
        });
    }

    public function canView(Job $job): bool
    {
        return $this->visible(Job::query()->whereKey($job->id))->exists();
    }

    public function assertView(Job $job): void
    {
        if (! $this->canView($job)) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This job doesn’t exist or you can’t see it.');
        }
    }

    public function canUpdate(Job $job): bool
    {
        if (in_array($job->company_id, $this->access->companiesWhere(Permissions::JOB_UPDATE), true)) {
            return true;
        }
        if (! in_array($job->company_id, $this->access->companiesWhere(Permissions::JOB_UPDATE_OWN), true)) {
            return false;
        }

        // Guests with "change own" may update jobs shared with them; staff, jobs they own or created.
        return $this->access->isGuestIn($job->company_id) || $job->owner_id === $this->userId() || $job->created_by === $this->userId();
    }

    public function assertUpdate(Job $job): void
    {
        $this->assertView($job);
        if (! $this->canUpdate($job)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t change this job.');
        }
    }

    /** @return list<string> */
    public function companiesWhere(string $permission): array
    {
        return array_values(array_filter($this->access->companiesWhere($permission), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    public function can(string $permission, string $companyId): bool
    {
        return in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    public function assert(string $permission, string $companyId, string $message): void
    {
        if (! $this->can($permission, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    /** Holds the permission group-wide (a group-level role). */
    public function canGroupWide(string $permission): bool
    {
        return $this->access->allowsGroupWide($permission);
    }

    public function isGuestIn(string $companyId): bool
    {
        return $this->access->isGuestIn($companyId);
    }

    /** Internal notes: never for guests, and only with the permission. */
    public function seesInternal(string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && $this->can(Permissions::COMMENT_INTERNAL, $companyId);
    }
}
