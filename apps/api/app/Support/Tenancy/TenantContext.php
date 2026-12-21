<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use InvalidArgumentException;
use Ramsey\Uuid\Uuid;

/**
 * Who a request (or queued job) acts for: one group, the companies the actor may
 * see within it, and the acting user. Immutable; build a new one to change it.
 *
 * See docs/architecture/tenancy-and-isolation.md.
 */
final readonly class TenantContext
{
    /**
     * @param  list<string>  $companyIds  Companies visible to the actor (UUIDs). Empty = group-level only.
     * @param  list<string>  $guestCompanyIds  Companies where the actor is a guest: only granted records are visible there.
     * @param  list<string>  $grantIds  Record ids shared with the actor as a guest.
     */
    public function __construct(
        public string $groupId,
        public array $companyIds = [],
        public ?string $userId = null,
        public array $guestCompanyIds = [],
        public array $grantIds = [],
    ) {
        self::assertUuid($groupId, 'groupId');
        foreach ([...$companyIds, ...$guestCompanyIds] as $id) {
            self::assertUuid($id, 'companyIds');
        }
        foreach ($grantIds as $id) {
            self::assertUuid($id, 'grantIds');
        }
        if ($userId !== null) {
            self::assertUuid($userId, 'userId');
        }
    }

    /** The company new records are written to when exactly one company is in scope. */
    public function activeCompanyId(): ?string
    {
        return count($this->companyIds) === 1 ? $this->companyIds[0] : null;
    }

    public function isGuestIn(string $companyId): bool
    {
        return in_array($companyId, $this->guestCompanyIds, true);
    }

    public function canSeeCompany(string $companyId): bool
    {
        return in_array($companyId, $this->companyIds, true);
    }

    private static function assertUuid(string $value, string $field): void
    {
        if (! Uuid::isValid($value)) {
            throw new InvalidArgumentException("Tenant context {$field} must be a UUID.");
        }
    }
}
