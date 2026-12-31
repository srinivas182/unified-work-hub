<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Inbox\Broadcasts\InboxChanged;
use App\Modules\Inbox\Models\BlockedSender;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Blocking senders from a conversation, and the list to unblock them (Sprint 57G).
 * A block covers the inbox the email came to: one company's, or the group's.
 */
final readonly class BlockedSenders
{
    public function __construct(private InboxAccess $access, private AuditTrail $audit) {}

    /** @return Collection<int, BlockedSender> */
    public function list(): Collection
    {
        return BlockedSender::query()->orderByDesc('created_at')->limit(500)->get()
            ->filter(fn (BlockedSender $b): bool => $this->access->can(Permissions::VIEW, $b->company_id))->values();
    }

    /** Blocks the conversation's sender (or their whole domain) and moves it to Possible spam. */
    public function blockFrom(Conversation $conversation, bool $wholeDomain): BlockedSender
    {
        $this->access->assert(Permissions::REPLY, $conversation->company_id, 'You can’t work on these emails.');
        $email = mb_strtolower((string) $conversation->contact_email);
        $domain = MailSafety::domainOf($email);
        if ($domain === '') {
            throw new ProblemException(422, 'no-sender', 'No email address', 'This conversation has no email address to block.');
        }
        if ($wholeDomain && in_array($domain, SpamGuard::PUBLIC_DOMAINS, true)) {
            throw new ProblemException(422, 'public-domain', 'Too wide', "Lots of people use {$domain}, so block just this address instead.");
        }
        $address = $wholeDomain ? '@'.$domain : $email;

        return DB::transaction(function () use ($conversation, $address): BlockedSender {
            $blocked = BlockedSender::query()
                ->when($conversation->company_id === null, fn ($q) => $q->whereNull('company_id'), fn ($q) => $q->where('company_id', $conversation->company_id))
                ->where('address', $address)->first()
                ?? BlockedSender::create(['company_id' => $conversation->company_id, 'address' => $address, 'created_by' => $this->access->userId()]);
            $conversation->forceFill(['status' => 'spam'])->save();
            $this->audit->record('inbox.sender.blocked', 'inbox_blocked_sender', $blocked->id, $conversation->company_id, ['after' => ['address' => $address]]);
            broadcast(new InboxChanged($conversation->company_id, $conversation->id));

            return $blocked;
        });
    }

    public function unblock(string $id): void
    {
        $blocked = BlockedSender::query()->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That sender isn’t blocked.');
        $this->access->assert(Permissions::REPLY, $blocked->company_id, 'You can’t change these blocks.');
        $blocked->delete();
        $this->audit->record('inbox.sender.unblocked', 'inbox_blocked_sender', $blocked->id, $blocked->company_id, ['before' => ['address' => $blocked->address]]);
    }
}
