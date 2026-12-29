<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqStaff;
use App\Support\Http\ProblemException;

/**
 * What each HQ role may do. Deliberately small and fixed: HQ is our own team,
 * and every action is in the HQ audit log.
 */
final class HqAccess
{
    public const CUSTOMERS_VIEW = 'customers.view';

    public const CUSTOMERS_PAUSE = 'customers.pause';

    public const FEATURES_MANAGE = 'features.manage';

    public const PACKAGES_MANAGE = 'packages.manage';

    public const SUBSCRIPTIONS_MANAGE = 'subscriptions.manage';

    public const REGISTRY_MANAGE = 'registry.manage';

    public const AUDIT_VIEW = 'audit.view';

    public const STAFF_MANAGE = 'staff.manage';

    /** Platform keys (Microsoft, Google, Meta, AI…), ADR-0043. */
    public const PLATFORM_MANAGE = 'platform.manage';

    /** Security reports to the bug bounty: unfixed findings, so admins and owners only (ADR-0132). */
    public const SECURITY_MANAGE = 'security.manage';

    /** Cells: build an enterprise cell, move a group between cells (ADR-0133). */
    public const CELLS_MANAGE = 'cells.manage';

    /** The pilot: the board, weekly check-ins and pilot feedback (Sprint 49B, ADR-0142). */
    public const PILOT_MANAGE = 'pilot.manage';

    /** The public website: pages, blog posts and the AI drafts waiting for review (Sprint 55C, ADR-0155). */
    public const SITE_MANAGE = 'site.manage';

    /** @var array<string, list<string>> */
    private const ROLES = [
        HqStaff::ROLE_ADMIN => [self::CUSTOMERS_VIEW, self::CUSTOMERS_PAUSE, self::FEATURES_MANAGE, self::PACKAGES_MANAGE,
            self::SUBSCRIPTIONS_MANAGE, self::REGISTRY_MANAGE, self::AUDIT_VIEW, self::PLATFORM_MANAGE, self::SECURITY_MANAGE, self::CELLS_MANAGE, self::PILOT_MANAGE, self::SITE_MANAGE],
        HqStaff::ROLE_SUPPORT => [self::CUSTOMERS_VIEW, self::CUSTOMERS_PAUSE, self::FEATURES_MANAGE, self::AUDIT_VIEW, self::PILOT_MANAGE],
        HqStaff::ROLE_FINANCE => [self::CUSTOMERS_VIEW, self::PACKAGES_MANAGE, self::SUBSCRIPTIONS_MANAGE, self::AUDIT_VIEW],
    ];

    public static function allows(HqStaff $staff, string $ability): bool
    {
        return $staff->role === HqStaff::ROLE_OWNER || in_array($ability, self::ROLES[$staff->role] ?? [], true);
    }

    /** @return list<string> */
    public static function abilities(HqStaff $staff): array
    {
        if ($staff->role === HqStaff::ROLE_OWNER) {
            return [self::CUSTOMERS_VIEW, self::CUSTOMERS_PAUSE, self::FEATURES_MANAGE, self::PACKAGES_MANAGE,
                self::SUBSCRIPTIONS_MANAGE, self::REGISTRY_MANAGE, self::AUDIT_VIEW, self::STAFF_MANAGE, self::PLATFORM_MANAGE, self::SECURITY_MANAGE, self::CELLS_MANAGE, self::PILOT_MANAGE, self::SITE_MANAGE];
        }

        return self::ROLES[$staff->role] ?? [];
    }

    public static function authorize(HqStaff $staff, string $ability): void
    {
        if (! self::allows($staff, $ability)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Your HQ role can’t do this.');
        }
    }
}
