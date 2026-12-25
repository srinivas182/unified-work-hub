<?php

declare(strict_types=1);

namespace App\Modules\Assets\Services;

use App\Modules\Assets\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/** Who may see, report on, manage and maintain assets in a company: per company, never guests (on top of row-level security). */
final readonly class AssetsAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function userId(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    public function userIdOrNull(): ?string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? null : (string) $id;
    }

    public function can(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    /** Seeing assets comes with any assets permission. */
    public function canSee(string $companyId): bool
    {
        foreach ([Permissions::VIEW, Permissions::REPORT, Permissions::MANAGE, Permissions::MAINTAIN] as $p) {
            if ($this->can($p, $companyId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The companies whose equipment this person can see.
     *
     * @return list<string>
     */
    public function visibleCompanies(): array
    {
        $ids = [];
        foreach ([Permissions::VIEW, Permissions::REPORT, Permissions::MANAGE, Permissions::MAINTAIN] as $p) {
            $ids = [...$ids, ...$this->access->companiesWhere($p)];
        }

        return array_values(array_filter(array_unique($ids), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    public function assert(string $permission, string $companyId, string $message): void
    {
        if (! $this->can($permission, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    public function assertSee(string $companyId): void
    {
        if (! $this->canSee($companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see equipment for this company.');
        }
    }
}
