<?php

declare(strict_types=1);

namespace App\Modules\Approvals;

final class Permissions
{
    public const CREATE = 'approvals.request.create';

    public const VIEW = 'approvals.request.view';

    public const MANAGE = 'approvals.rule.manage';

    public const SUBJECT_TYPES = ['quote', 'purchase', 'expense', 'discount', 'leave', 'contract', 'timesheet', 'payroll', 'supplier_payment', 'other'];
}
