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

    /**
     * Invites a new member of staff (the baseline `staff` role) by email or cell. Callers must already have checked the signed-in person keeps staff records in that company.
     * Identity sends the email; for a cell number a WhatsApp link to share is returned.
     *
     * @return array{invitation_id: string, link: string, whatsapp_url: string|null}
     */
    public function inviteStaff(string $companyId, ?string $email, ?string $phone): array;
}
