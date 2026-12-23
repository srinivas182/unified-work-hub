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
}
