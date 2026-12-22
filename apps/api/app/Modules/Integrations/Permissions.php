<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

/** Integrations permissions (declared in module.json, ADR-0020). */
final class Permissions
{
    public const VIEW = 'integrations.connection.view';

    public const MANAGE = 'integrations.connection.manage';
}
