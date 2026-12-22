<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\MailProviders\MailProviders;
use App\Modules\Inbox\MailProviders\WhatsAppCloud;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Integrations\Contracts\IntegrationSource;

/** Mailboxes and WhatsApp numbers, shown on the Integrations page (ADR-0043). */
final readonly class InboxIntegrationSource implements IntegrationSource
{
    private const PROVIDERS = [
        Mailbox::KIND_MICROSOFT => 'microsoft_mail',
        Mailbox::KIND_GOOGLE => 'google_mail',
        Mailbox::KIND_IMAP => 'imap',
        Mailbox::KIND_FORWARDING => 'forwarding',
        Mailbox::KIND_WHATSAPP => 'whatsapp',
    ];

    public function __construct(private Mailboxes $mailboxes, private MailProviders $providers, private WhatsAppCloud $whatsapp) {}

    public function connections(): array
    {
        $out = [];
        foreach ($this->mailboxes->list() as $mailbox) {
            if ($mailbox->status === Mailbox::STATUS_DISCONNECTED || ! isset(self::PROVIDERS[$mailbox->kind])) {
                continue;
            }
            $status = match (true) {
                $mailbox->status === Mailbox::STATUS_PAUSED => 'paused',
                $mailbox->status === Mailbox::STATUS_NEEDS_RECONNECT, $mailbox->last_error !== null => 'needs_attention',
                default => 'connected',
            };
            $out[] = [
                'provider' => self::PROVIDERS[$mailbox->kind],
                'id' => $mailbox->id,
                'company_id' => $mailbox->company_id,
                'label' => $mailbox->name.' · '.$mailbox->address,
                'status' => $status,
                'detail' => $mailbox->last_error,
            ];
        }

        return $out;
    }

    public function availability(): array
    {
        $available = $this->providers->available();

        return [
            'microsoft_mail' => $available['microsoft'] ?? false,
            'google_mail' => $available['google'] ?? false,
            'whatsapp' => $this->whatsapp->configured(),
            'imap' => true,
            'forwarding' => true,
        ];
    }
}
