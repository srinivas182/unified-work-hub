<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Message;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\Log;

final readonly class ClientMessenger implements ClientMessages
{
    public function __construct(private Replies $replies) {}

    public function tellJobClient(string $jobId, string $text): string
    {
        $conversation = Conversation::query()->with('mailbox')->where('job_id', $jobId)->latest('last_message_at')->first();
        if ($conversation === null) {
            return 'no_conversation';
        }
        if ($conversation->channel === 'whatsapp' && ($conversation->window_closes_at === null || $conversation->window_closes_at->isPast())) {
            return 'window_closed';
        }
        try {
            $this->replies->reply($conversation, $text, [], null, true, null, checkAccess: false);

            return 'sent';
        } catch (ProblemException $e) {
            Log::info('Automated client message not sent', ['conversation' => $conversation->id, 'reason' => $e->type]);

            return 'failed';
        }
    }

    public function jobMessage(string $jobId, string $messageId): ?array
    {
        $m = Message::query()->with('conversation')->find($messageId);
        if (! $m instanceof Message || $m->conversation === null || $m->conversation->job_id !== $jobId) {
            return null;
        }
        $body = trim((string) ($m->text_body ?? $m->snippet ?? ''));
        // Quoted history below an email reply isn't needed on the ticket.
        $body = trim((string) preg_replace('/\n(On .{5,200} wrote:|-{2,} ?Original Message ?-{2,}|From: .+\nSent: ).*$/s', '', $body));

        return ['direction' => $m->direction, 'author' => (string) ($m->from_name ?? $m->conversation->contact_name ?? ($m->direction === 'in' ? 'Client' : 'Us')),
            'body' => mb_substr($body !== '' ? $body : '(no text)', 0, 8000), 'channel' => $m->conversation->channel === 'whatsapp' ? 'whatsapp' : 'email'];
    }

    public function inboundWhatsApp(string $messageId): ?array
    {
        $m = Message::query()->find($messageId);
        if (! $m instanceof Message || $m->direction !== 'in' || $m->from_phone === null) {
            return null;
        }

        return ['phone' => $m->from_phone, 'body' => mb_substr(trim((string) ($m->text_body ?? '')), 0, 500)];
    }
}
