<?php

declare(strict_types=1);

namespace App\Modules\Clients;

/** Permission names declared in module.json, as constants. */
final class Permissions
{
    public const VIEW = 'clients.client.view';

    public const MANAGE = 'clients.client.manage';

    /** Sprint 27A: ask clients for FICA documents and see them. */
    public const DOCUMENTS = 'clients.documents.manage';
}
