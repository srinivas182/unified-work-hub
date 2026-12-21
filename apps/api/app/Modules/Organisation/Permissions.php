<?php

declare(strict_types=1);

namespace App\Modules\Organisation;

/** Permission names declared in module.json, as constants (checked by a test). */
final class Permissions
{
    public const GROUP_VIEW = 'organisation.group.view';

    public const GROUP_MANAGE = 'organisation.group.manage';

    public const COMPANY_VIEW = 'organisation.company.view';

    public const COMPANY_MANAGE = 'organisation.company.manage';

    public const BRANDING_MANAGE = 'organisation.branding.manage';

    public const DOMAIN_MANAGE = 'organisation.domain.manage';
}
