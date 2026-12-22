<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Broadcasts\InboxChanged;
use App\Modules\Inbox\Contracts\InboxRouting;
use App\Modules\Inbox\Models\Attachment;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Message;
use Illuminate\Support\Facades\DB;

/** The inbox side of request routing (ADR-0031). Callers run with the group's companies in scope. */
final readonly class RoutingBridge implements InboxRouting
{
    public function brief(string $conversationId): ?array
    {
        $c = Conversation::query()->find($conversationId);
        if ($c === null) {
            return null;
        }
        $first = Message::query()->where('conversation_id', $c->id)->where('direction', 'in')->orderBy('sent_at')->first();

        return [
            'id' => $c->id,
            'channel' => $c->channel,
            'mailbox_id' => $c->mailbox_id,
            'company_id' => $c->company_id,
            'job_id' => $c->job_id,
            'subject' => $c->subject,
            'text' => mb_substr(trim((string) ($first->text_body ?? '')), 0, 4000),
            'contact_name' => $c->contact_name,
            'contact_email' => $c->contact_email,
            'contact_phone' => $c->contact_phone,
        ];
    }

    public function attachJob(string $conversationId, string $jobId, string $jobCompanyId, ?string $moveTo): void
    {
        $c = Conversation::query()->find($conversationId);
        if ($c === null) {
            return;
        }
        DB::transaction(function () use ($c, $jobId, $jobCompanyId, $moveTo): void {
            $values = $c->job_id === null ? ['job_id' => $jobId, 'job_company_id' => $jobCompanyId] : [];
            if ($moveTo !== null && $c->company_id === null) {
                $values['company_id'] = $moveTo;
                Message::query()->where('conversation_id', $c->id)->update(['company_id' => $moveTo]);
                Attachment::query()->whereIn('message_id', Message::query()->where('conversation_id', $c->id)->select('id'))->update(['company_id' => $moveTo]);
            }
            if ($values !== []) {
                $c->forceFill($values)->save();
            }
        });
        broadcast(new InboxChanged($c->company_id, $c->id));
    }
}
