<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Listeners;

use App\Modules\Approvals\Services\QuickApprovals;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\WhatsAppActionPressed;

/** Approve / Reject pressed on WhatsApp: decide, then answer on WhatsApp. */
final readonly class DecideFromWhatsApp
{
    public function __construct(private QuickApprovals $quick, private WhatsAppActions $whatsapp) {}

    public function handle(WhatsAppActionPressed $event): void
    {
        if (! str_starts_with($event->payload, 'uwh:apr:')) {
            return;
        }
        $result = $this->quick->fromWhatsApp($event->payload, $event->phone);
        if ($result['message'] !== '') {
            $this->whatsapp->reply($event->companyId, $event->phone, $result['message']);
        }
    }
}
