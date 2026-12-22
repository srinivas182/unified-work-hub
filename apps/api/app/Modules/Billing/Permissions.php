<?php

declare(strict_types=1);

namespace App\Modules\Billing;

/** Billing permissions (declared in module.json, ADR-0020). */
final class Permissions
{
    public const VIEW = 'billing.quote.view';

    public const MANAGE = 'billing.quote.manage';

    public const SETTINGS = 'billing.settings.manage';
}
