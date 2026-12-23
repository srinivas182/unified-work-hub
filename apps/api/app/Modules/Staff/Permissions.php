<?php

declare(strict_types=1);

namespace App\Modules\Staff;

/** Staff permissions (declared in module.json, ADR-0020). Managers see their own team without it; everyone sees their own record. */
final class Permissions
{
    /** Add staff, keep their records, start onboarding and leaving checklists. */
    public const MANAGE = 'staff.record.manage';
}
