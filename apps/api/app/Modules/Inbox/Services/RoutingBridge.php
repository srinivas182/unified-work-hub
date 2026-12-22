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
        return $this->briefs([$conversationId])[$conversationId] ?? null;
    }

    public function briefs(array $conversationIds): array
    {
        if ($conversationIds === []) {
            return [];
        }
        $conversations = Conversation::query()->whereIn('id', $conversationIds)->get();
        // The first incoming message of each conversation, in one query.
        $first = Message::query()->select(['conversation_id', 'text_body'])->distinct('conversation_id')
            ->whereIn('conversation_id', $conversations->modelKeys())->where('direction', 'in')
            ->orderBy('conversation_id')->orderBy('sent_at')->get()->keyBy('conversation_id');
        $briefs = [];
        foreach ($conversations as $c) {
            $briefs[$c->id] = [
                'id' => $c->id,
                'channel' => $c->channel,
                'mailbox_id' => $c->mailbox_id,
                'company_id' => $c->company_id,
                'job_id' => $c->job_id,
                'subject' => $c->subject,
                'text' => mb_substr(trim((string) ($first->get($c->id)->text_body ?? '')), 0, 4000),
                'contact_name' => $c->contact_name,
                'contact_email' => $c->contact_email,
                'contact_phone' => $c->contact_phone,
            ];
        }

        return $briefs;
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
