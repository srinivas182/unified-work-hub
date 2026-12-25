<?php

declare(strict_types=1);

namespace App\Modules\Field\Services;

use App\Modules\Field\Models\Visit;
use App\Modules\Field\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/** Who may do what in field service (Sprint 42A). */
final readonly class FieldAccess
{
    public function __construct(private Access $access, private People $people, private Jobs $jobs, private AuthFactory $auth) {}

    public function can(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    public function assertDispatch(string $companyId): void
    {
        if (! $this->can(Permissions::DISPATCH, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t plan visits for this company.');
        }
    }

    public function me(): string
    {
        $id = $this->auth->guard()->id();

        return is_string($id) ? $id : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in first.');
    }

    public function job(string $jobId): JobRef
    {
        return $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'This job doesn’t exist or you can’t see it.');
    }

    /** A visit this person may see: they plan for its company, or it's theirs. */
    public function visit(string $id): Visit
    {
        $v = Visit::query()->find($id);
        if (! $v instanceof Visit || (! $this->can(Permissions::DISPATCH, $v->company_id) && $v->technician_id !== $this->me())) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This visit doesn’t exist or isn’t yours.');
        }

        return $v;
    }

    /**
     * People a visit can be given to.
     *
     * @return list<array{id: string, name: string}>
     */
    public function technicians(string $companyId): array
    {
        return array_values(array_map(fn (array $p): array => ['id' => (string) $p['id'], 'name' => (string) $p['name']], $this->people->assignable($companyId)));
    }

    public function assertTechnician(string $userId, string $companyId): void
    {
        if (! $this->people->isAssignable($userId, $companyId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Pick someone in this company.', ['errors' => ['technician_id' => ['Not in this company.']]]);
        }
    }

    /** @return list<string> companies this person plans visits for */
    public function dispatchCompanies(): array
    {
        return array_values(array_filter($this->access->companiesWhere(Permissions::DISPATCH), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }
}
