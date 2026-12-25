<?php

declare(strict_types=1);

namespace App\Modules\Expenses;

/** Expense permissions (declared in module.json, ADR-0020, ADR-0123). */
final class Permissions
{
    /** Claim your own expenses. */
    public const CLAIM = 'expenses.claim.create';

    /** See everyone's claims in the company. */
    public const VIEW_ALL = 'expenses.claim.view_all';

    /** Mark approved claims as paid. */
    public const PAY = 'expenses.claim.pay';

    /** Set the rate per kilometre and when a receipt is needed. */
    public const SETTINGS = 'expenses.settings.manage';
}
