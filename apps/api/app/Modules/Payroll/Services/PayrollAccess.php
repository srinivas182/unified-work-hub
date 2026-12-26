<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Identity\Contracts\Access;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/** Who may see and change a company's payroll: per company, never guests (on top of row-level security). */
final readonly class PayrollAccess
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

    /** @return list<string> */
    public function companies(string $permission): array
    {
        return array_values(array_filter($this->access->companiesWhere($permission), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    public function assert(string $permission, string $companyId, string $message): void
    {
        if (! $this->can($permission, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }
}
