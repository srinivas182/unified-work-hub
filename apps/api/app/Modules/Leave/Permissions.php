<?php

declare(strict_types=1);

namespace App\Modules\Leave;

/** Leave permissions (declared in module.json, ADR-0020). Everyone sees their own leave; managers see their team's. */
final class Permissions
{
    /** Set up leave types, the working week and company days off; see everyone's balances; correct balances. */
    public const MANAGE = 'leave.settings.manage';
}
