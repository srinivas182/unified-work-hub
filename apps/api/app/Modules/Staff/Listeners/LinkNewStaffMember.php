<?php

declare(strict_types=1);

namespace App\Modules\Staff\Listeners;

use App\Modules\Identity\Events\InvitationAccepted;
use App\Modules\Staff\Services\StaffRecords;

/** A new starter accepted their invite: link their staff record to their account. */
final readonly class LinkNewStaffMember
{
    public function __construct(private StaffRecords $staff) {}

    public function handle(InvitationAccepted $event): void
    {
        $this->staff->joined($event->invitationId, $event->userId);
    }
}
