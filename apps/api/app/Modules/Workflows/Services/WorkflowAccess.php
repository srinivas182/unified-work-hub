<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Workflows\Models\Workflow;
use App\Modules\Workflows\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

final readonly class WorkflowAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function me(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    public function can(string $permission, ?string $companyId): bool
    {
        if ($companyId === null) {
            return $this->access->allowsGroupWide($permission);
        }

        return ! $this->access->isGuestIn($companyId) && ($this->access->allowsGroupWide($permission) || in_array($companyId, $this->access->companiesWhere($permission), true));
    }

    public function assert(string $permission, ?string $companyId, string $message): void
    {
        if (! $this->can($permission, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    /**
     * @param  Builder<Workflow>  $query
     * @return Builder<Workflow>
     */
    public function visible(Builder $query): Builder
    {
        $companies = array_values(array_filter($this->access->companiesWhere(Permissions::VIEW), fn (string $c): bool => ! $this->access->isGuestIn($c)));
        $groupWide = $this->access->allowsGroupWide(Permissions::VIEW);

        return $query->where(fn (Builder $q) => $q->whereIn('company_id', $companies)
            ->when($groupWide || $companies !== [], fn (Builder $q2) => $q2->orWhereNull('company_id')));
    }

    public function workflow(string $id): Workflow
    {
        return $this->visible(Workflow::query())->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That workflow doesn’t exist or you can’t see it.');
    }
}
