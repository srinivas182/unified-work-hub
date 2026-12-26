<?php

declare(strict_types=1);

namespace App\Modules\Time\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Time\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/** Who may log time and see the team's timesheets, per company, never guests (on top of row-level security). */
final readonly class TimeAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function userId(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    public function can(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    /**
     * Companies where the signed-in person holds a permission (Sprint 53A insights).
     *
     * @return list<string>
     */
    public function companiesIn(string $permission): array
    {
        return array_values($this->access->companiesWhere($permission));
    }

    public function assertLog(string $companyId): void
    {
        if (! $this->can(Permissions::LOG, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t log time in this company.');
        }
    }

    public function assertTeam(string $companyId): void
    {
        if (! $this->can(Permissions::TEAM, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see other people’s timesheets in this company.');
        }
    }
}
