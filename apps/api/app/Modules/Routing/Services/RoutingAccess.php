<?php

declare(strict_types=1);

namespace App\Modules\Routing\Services;

use App\Modules\Identity\Contracts\Access;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

final readonly class RoutingAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function me(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    public function groupWide(string $permission): bool
    {
        return $this->access->allowsGroupWide($permission);
    }

    public function assertGroupWide(string $permission, string $message): void
    {
        if (! $this->groupWide($permission)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    public function inCompany(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }
}
