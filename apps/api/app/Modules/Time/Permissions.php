<?php

declare(strict_types=1);

namespace App\Modules\Time;

/** Timesheet permissions (declared in module.json, ADR-0020). */
final class Permissions
{
    /** Log your own time (everyone who works in the company, by default). */
    public const LOG = 'time.entry.log';

    /** See everyone's timesheets in the company. */
    public const TEAM = 'time.team.view';

    /** See money on jobs (cost against budget) and set budgets; bill hours. */
    public const COST = 'time.cost.view';

    /** Set people's hourly cost and bill rates (sensitive: close to pay). */
    public const RATES = 'time.rates.manage';
}
