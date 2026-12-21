<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Inbox\Models\InboxRoute;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Permissions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mailboxes that feed shared inboxes (ADR-0023). A company (or the group)
 * can have several: a forwarding address works straight away with any email
 * provider; a connected Microsoft 365 or Google mailbox also sends replies
 * from the real address.
 */
final readonly class Mailboxes
{
    public function __construct(
        private InboxAccess $access,
        private Organisations $organisations,
        private TenantContextManager $tenancy,
        private AuditTrail $audit,
    ) {}

    /** @return Collection<int, Mailbox> */
    public function list(string $permission = Permissions::VIEW): Collection
    {
        return $this->access->visible(Mailbox::query(), $permission)->orderBy('name')->get();
    }

    public function createForwarding(?string $companyId, string $name, ?string $publicAddress): Mailbox
    {
        $this->assertManage($companyId);
        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No workspace.');
        $token = strtolower(Str::random(12));
        $token = (string) preg_replace('/[^a-z0-9]/', 'x', $token);

        return DB::transaction(function () use ($companyId, $name, $publicAddress, $group, $token): Mailbox {
            $mailbox = Mailbox::create([
                'company_id' => $companyId,
                'name' => $name,
                'kind' => Mailbox::KIND_FORWARDING,
                'address' => "{$group->slug}.{$token}@".config('uwh.inbox.inbound_domain'),
                'public_address' => $publicAddress !== null ? strtolower($publicAddress) : null,
                'status' => Mailbox::STATUS_ACTIVE,
                'created_by' => $this->access->userId(),
            ]);
            InboxRoute::create(['key' => "fwd:{$token}", 'group_id' => $mailbox->group_id, 'company_id' => $companyId, 'mailbox_id' => $mailbox->id]);
            $this->audit->record('inbox.mailbox.created', 'mailbox', $mailbox->id, $companyId, ['after' => ['name' => $name]]);

            return $mailbox;
        });
    }

    /**
     * Adds a connected mailbox, or refreshes the tokens of one already
     * connected with the same address (reconnecting keeps its history).
     *
     * @param  array<string, mixed>  $credentials
     */
    public function saveConnected(?string $companyId, string $name, string $kind, string $address, array $credentials, string $userId): Mailbox
    {
        return DB::transaction(function () use ($companyId, $name, $kind, $address, $credentials, $userId): Mailbox {
            $mailbox = Mailbox::query()->where('kind', $kind)->where('address', $address)
                ->where(fn ($q) => $companyId === null ? $q->whereNull('company_id') : $q->where('company_id', $companyId))
                ->first();
            $reconnect = $mailbox !== null;
            $mailbox ??= new Mailbox(['company_id' => $companyId, 'kind' => $kind, 'address' => $address, 'name' => $name, 'created_by' => $userId]);
            $mailbox->fill(['credentials' => $credentials, 'status' => Mailbox::STATUS_ACTIVE, 'last_error' => null])->save();
            InboxRoute::query()->updateOrCreate(['key' => "sync:{$mailbox->id}"], ['group_id' => $mailbox->group_id, 'company_id' => $companyId, 'mailbox_id' => $mailbox->id]);
            $this->audit->record('inbox.mailbox.connected', 'mailbox', $mailbox->id, $companyId, ['after' => ['name' => $mailbox->name, 'kind' => $kind, 'reconnected' => $reconnect]], $userId);

            return $mailbox;
        });
    }

    public function update(Mailbox $mailbox, ?string $name, bool $publicAddressSet, ?string $publicAddress, ?bool $paused): Mailbox
    {
        $this->assertManage($mailbox->company_id);
        if ($mailbox->status === Mailbox::STATUS_DISCONNECTED) {
            throw new ProblemException(409, 'disconnected', 'Disconnected', 'Connect this mailbox again before changing it.');
        }
        if ($name !== null) {
            $mailbox->name = $name;
        }
        if ($publicAddressSet && $mailbox->kind === Mailbox::KIND_FORWARDING) {
            $mailbox->public_address = $publicAddress !== null ? strtolower($publicAddress) : null;
        }
        if ($paused !== null) {
            $mailbox->status = $paused ? Mailbox::STATUS_PAUSED : Mailbox::STATUS_ACTIVE;
        }
        $mailbox->save();

        return $mailbox;
    }

    /** Stops mail coming in and forgets the provider's tokens. Conversations stay. */
    public function disconnect(Mailbox $mailbox): void
    {
        $this->assertManage($mailbox->company_id);
        DB::transaction(function () use ($mailbox): void {
            $mailbox->forceFill(['status' => Mailbox::STATUS_DISCONNECTED, 'credentials' => null, 'sync_cursor' => null])->save();
            InboxRoute::query()->where('mailbox_id', $mailbox->id)->delete();
            $this->audit->record('inbox.mailbox.disconnected', 'mailbox', $mailbox->id, $mailbox->company_id, ['before' => ['name' => $mailbox->name]]);
        });
    }

    public function assertManage(?string $companyId): void
    {
        $this->access->assert(Permissions::MANAGE, $companyId, $companyId === null
            ? 'Only group admins can set up the group’s inbox.'
            : 'You can’t set up inboxes for this company.');
        if ($companyId !== null && ! in_array($companyId, $this->organisations->companyIds(), true)) {
            throw new ProblemException(422, 'unknown-company', 'Unknown company', 'That company isn’t in this workspace.');
        }
        $this->tenancy->current() ?? throw new \LogicException('No tenant context.');
    }
}
