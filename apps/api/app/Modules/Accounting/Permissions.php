<?php

declare(strict_types=1);

namespace App\Modules\Accounting;

/** Accounting permissions (declared in module.json, ADR-0020). */
final class Permissions
{
    public const VIEW = 'accounting.books.view';

    public const MANAGE = 'accounting.books.manage';

    public const REOPEN = 'accounting.periods.reopen';

    public const POST = 'accounting.journals.post';
}
