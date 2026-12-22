<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Inbox\Models\Conversation;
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
}
