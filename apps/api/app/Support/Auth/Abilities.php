<?php

declare(strict_types=1);

namespace App\Support\Auth;

/**
 * Gate abilities shared between modules. The Identity module defines them;
 * other modules only ask (`Gate::authorize(...)`), so no module reads another
 * module's membership data.
 */
final class Abilities
{
    /** Rename the group, add or archive companies. */
    public const MANAGE_GROUP = 'manage-group';

    /** Change a company's details, branding and web addresses. Argument: company id. */
    public const MANAGE_COMPANY = 'manage-company';
}
