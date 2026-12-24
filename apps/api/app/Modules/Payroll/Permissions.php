<?php

declare(strict_types=1);

namespace App\Modules\Payroll;

/** Payroll permissions (declared in module.json, ADR-0020). Everyone sees their own payslips; only these people see others' pay. */
final class Permissions
{
    /** Set up pay, see everyone's salaries, run payroll. */
    public const MANAGE = 'payroll.pay.manage';
}
