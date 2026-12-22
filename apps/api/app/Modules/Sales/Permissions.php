<?php

declare(strict_types=1);

namespace App\Modules\Sales;

/** Sales permissions (declared in module.json, ADR-0020). */
final class Permissions
{
    public const VIEW = 'sales.deal.view';

    public const MANAGE = 'sales.deal.manage';

    public const PIPELINE = 'sales.pipeline.manage';
}
