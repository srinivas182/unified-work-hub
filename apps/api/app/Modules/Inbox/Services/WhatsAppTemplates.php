<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\MailProviders\MailboxNeedsReconnect;
use App\Modules\Inbox\MailProviders\WhatsAppCloud;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Mailbox;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Cache\Repository as Cache;

/** Approved WhatsApp templates per number, cached for 10 minutes (templates are created and approved in Meta). */
final readonly class WhatsAppTemplates
{
    public function __construct(private WhatsAppCloud $whatsapp, private Cache $cache) {}

    /** @return list<array{name: string, language: string, category: string, body: string, variables: int}> */
    public function for(Mailbox $mailbox): array
    {
        if (! $mailbox->isWhatsApp() || $mailbox->account_id === null) {
            return [];
        }

        return $this->cache->remember("inbox-wa-templates:{$mailbox->id}", 600, function () use ($mailbox): array {
            try {
                return $this->whatsapp->templates($mailbox);
            } catch (MailboxNeedsReconnect) {
                return [];
            }
        });
    }

    /** @return array{name: string, language: string, category: string, body: string, variables: int} */
    public function find(Conversation $conversation, string $name, string $language): array
    {
        $mailbox = $conversation->mailbox ?? throw new \LogicException('Conversation without a mailbox.');
        foreach ($this->for($mailbox) as $template) {
            if ($template['name'] === $name && $template['language'] === $language) {
                return $template;
            }
        }

        throw new ProblemException(422, 'unknown-template', 'Template not found', 'That template isn’t approved for this WhatsApp number. Check it in Meta Business Manager.');
    }
}
