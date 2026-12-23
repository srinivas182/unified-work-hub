<?php

declare(strict_types=1);

namespace App\Modules\Desk\Services;

use App\Modules\Desk\Models\ClientLink;
use App\Modules\Desk\Models\Ticket;
use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\JobRef;
use App\Support\Mail\DocumentEmail;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Telling clients about their tickets (Sprint 25B): replies go back the way
 * the ticket came in (the email or WhatsApp conversation), otherwise by email
 * with a private link; when it's fixed, a one-tap rating.
 */
final readonly class ClientNotices
{
    public const LINK_DAYS = 90;

    /** The Inbox's messenger is looked up when needed: it depends on the Inbox, which opens tickets through us. */
    public function __construct(private Container $container, private WhatsAppActions $whatsapp, private CompanyMail $mail, private Organisations $organisations) {}

    /** @return string|null how it went: whatsapp, email, or null when there's no way to reach them */
    public function reply(Ticket $t, JobRef $ref, string $from, string $text): ?string
    {
        if ($t->conversation_source === 'inbox') {
            $sent = $this->container->make(ClientMessages::class)->tellJobClient($ref->id, $text);
            if ($sent === 'sent') {
                return $t->channel === 'whatsapp' ? 'whatsapp' : 'email';
            }
        }
        if ($t->requester_email === null) {
            return null;
        }
        $company = $this->companyName($t->company_id);
        $this->mail->mailer($t->company_id)->to($t->requester_email)->send(new DocumentEmail('ticket', "About your request {$ref->reference}: {$ref->title}", $company, $ref->reference,
            $t->requester_name ?? 'there', ["{$from} from {$company} wrote:"], $text, 'Reply or see your request', $this->url($t->company_id, $t->requester_email, $t->requester_phone),
            $this->organisations->mailBrand($t->company_id)->toView()['color'], null, $this->mail->from($t->company_id)));

        return 'email';
    }

    /**
     * A message on the ticket's Inbox conversation (Sprint 26-0), or null when it isn't on that conversation.
     *
     * @return array{direction: string, author: string, body: string, channel: string}|null
     */
    public function inboxMessage(string $jobId, string $messageId): ?array
    {
        return $this->container->make(ClientMessages::class)->jobMessage($jobId, $messageId);
    }

    /** The one-tap "how did we do?" when a ticket is fixed: WhatsApp buttons if we have their number, and email. */
    public function askRating(Ticket $t, JobRef $ref): void
    {
        $company = $this->companyName($t->company_id);
        if ($t->requester_phone !== null && $this->whatsapp->available($t->company_id)) {
            $this->whatsapp->send($t->company_id, $t->requester_phone, "{$company}: we fixed “{$ref->title}” ({$ref->reference}). How did we do?",
                ["uwh:rate:{$t->id}:good" => 'Good', "uwh:rate:{$t->id}:okay" => 'Okay', "uwh:rate:{$t->id}:bad" => 'Not good'],
                [$company, $ref->reference, $ref->title], 'uwh_ticket_fixed');
        }
        if ($t->requester_email !== null) {
            $url = $this->url($t->company_id, $t->requester_email, $t->requester_phone, "/{$ref->id}");
            $this->mail->mailer($t->company_id)->to($t->requester_email)->send(new DocumentEmail('ticket', "We fixed your request {$ref->reference}: how did we do?", $company, $ref->reference,
                $t->requester_name ?? 'there', ["We’ve fixed “{$ref->title}”.", 'One tap tells us how we did:'],
                null, 'Rate us', $url, $this->organisations->mailBrand($t->company_id)->toView()['color'], null, $this->mail->from($t->company_id),
                actions: [['label' => 'Good', 'url' => "{$url}?rate=good"], ['label' => 'Okay', 'url' => "{$url}?rate=okay"], ['label' => 'Not good', 'url' => "{$url}?rate=bad"]]));
        }
    }

    /** A fresh private link for a requester (old ones keep working until they run out). Call inside the workspace's context. */
    public function url(string $companyId, ?string $email, ?string $phone, string $path = ''): string
    {
        $token = Str::random(48);
        ClientLink::query()->create(['company_id' => $companyId, 'token_hash' => hash('sha256', $token), 'email' => $email !== null ? mb_strtolower($email) : null,
            'phone' => $phone, 'expires_at' => Carbon::now()->addDays(self::LINK_DAYS), 'created_at' => Carbon::now()]);
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/help/t/'.$token.$path;
    }

    private function companyName(string $companyId): string
    {
        return $this->organisations->companyNames()[$companyId] ?? ($this->organisations->currentGroup()->name ?? 'Support');
    }
}
