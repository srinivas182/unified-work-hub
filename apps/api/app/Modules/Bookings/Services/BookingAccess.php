<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Http\ProblemException;

/** Who may do what with bookings (Sprint 43A). */
final readonly class BookingAccess
{
    public function __construct(private Access $access) {}

    public function can(string $permission, string $companyId): bool
    {
        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    public function assert(string $permission, string $companyId, string $message): void
    {
        if (! $this->can($permission, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $message);
        }
    }

    public function assertSee(string $companyId): void
    {
        if (! $this->can(Permissions::VIEW, $companyId) && ! $this->can(Permissions::MANAGE, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see bookings for this company.');
        }
    }
}
