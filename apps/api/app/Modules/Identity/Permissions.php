<?php

declare(strict_types=1);

namespace App\Modules\Identity;

/** Permission names declared in module.json, as constants (checked by a test). */
final class Permissions
{
    public const PERSON_VIEW = 'identity.person.view';

    /** Hidden field: email addresses and cell numbers. */
    public const PERSON_VIEW_CONTACT = 'identity.person.view-contact';

    public const PERSON_MANAGE = 'identity.person.manage';

    public const INVITATION_VIEW = 'identity.invitation.view';

    public const INVITATION_CREATE = 'identity.invitation.create';

    public const ROLE_MANAGE = 'identity.role.manage';

    public const POLICY_UPDATE = 'identity.policy.update';

    /** Answer people's requests to delete their data (Sprint 31D). */
    public const PRIVACY_MANAGE = 'identity.privacy.manage';
}
