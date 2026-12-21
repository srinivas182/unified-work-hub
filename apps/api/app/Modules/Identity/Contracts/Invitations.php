<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Inviting people on behalf of the signed-in person, for modules that bring
 * outsiders in (e.g. sharing a job with a client). Identity checks the
 * person's permission to invite and the role, and sends the email.
 */
interface Invitations
{
    /**
     * @param  string  $role  A guest role key: guest_client, guest_supplier or guest_contributor.
     * @return array{invitation_id: string, link: string}
     */
    public function inviteGuest(string $companyId, string $email, string $role): array;
}
