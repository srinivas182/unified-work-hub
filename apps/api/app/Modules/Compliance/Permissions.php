<?php

declare(strict_types=1);

namespace App\Modules\Compliance;

/** Compliance permissions (declared in module.json, ADR-0020, ADR-0124). */
final class Permissions
{
    /** Do the checks that are due. */
    public const CHECK = 'compliance.check.do';

    /** See checks, records and certificates. */
    public const VIEW = 'compliance.record.view';

    /** Set up checks and keep certificates. */
    public const MANAGE = 'compliance.record.manage';

    /** Keep the POPIA records: the Information Officer, the register, requests and security compromises. */
    public const POPIA = 'compliance.popia.manage';
}
