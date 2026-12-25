<?php

declare(strict_types=1);

namespace App\Modules\Contracts;

/** Contracts permissions (declared in module.json, ADR-0020, ADR-0122). */
final class Permissions
{
    /** See the company's contracts. */
    public const VIEW = 'contracts.contract.view';

    /** Add and change contracts, renew or end them. */
    public const MANAGE = 'contracts.contract.manage';
}
