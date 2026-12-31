<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Inbox\Jobs\SyncMailbox;
use App\Modules\Inbox\MailProviders\ImapConnector;
use App\Modules\Inbox\MailProviders\MailboxNeedsReconnect;
use App\Modules\Inbox\MailProviders\WhatsAppCloud;
use App\Modules\Inbox\Models\InboxRoute;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Permissions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Mail\SmtpServer;
use App\Support\Security\PublicHost;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        private WhatsAppCloud $whatsapp,
        private InboxLinks $links,
        private ImapConnector $imap,
        private SmtpServer $smtp,
        private ReadableAddresses $addresses,
    ) {}

    /** @return Collection<int, Mailbox> */
    public function list(string $permission = Permissions::VIEW): Collection
    {
        $query = $this->access->visible(Mailbox::query(), $permission);
        // Everyone who works the inbox sees the group's own address (read only): client emails
        // to it are routed to their company, so "No mailboxes yet" would be wrong (tester, 30 Dec 2026).
        if ($permission === Permissions::VIEW && $this->access->viewsAnyCompany()) {
            $query->orWhere(fn ($q) => $q->whereNull('company_id'));
        }

        return $query->orderBy('name')->get();
    }

    public function createForwarding(?string $companyId, string $name, ?string $publicAddress, ?string $label = null): Mailbox
    {
        $this->assertManage($companyId);
        // Sprint 57D: readable, like ekasi-it-solutions@ or ekasi-it-solutions-support@ (owner's decision).
        $base = $this->base($companyId);

        return DB::transaction(function () use ($companyId, $name, $publicAddress, $base, $label): Mailbox {
            $local = $this->addresses->freeLocal($base, $label);
            $mailbox = Mailbox::create([
                'company_id' => $companyId,
                'name' => $name,
                'kind' => Mailbox::KIND_FORWARDING,
                'address' => ReadableAddresses::address($local),
                'public_address' => $publicAddress !== null ? strtolower($publicAddress) : null,
                'status' => Mailbox::STATUS_ACTIVE,
                'created_by' => $this->access->userId(),
            ]);
            $this->addresses->attach($mailbox, $local);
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

    /**
     * Connects any email account with IMAP and SMTP (Sprint 21A). We sign in
     * to both servers first, so a wrong password is caught here, not later.
     *
     * @param  array{name: string, address: string, password: string, imap_host: string, imap_port: int, smtp_host: string, smtp_port: int}  $d
     */
    public function connectImap(?string $companyId, array $d): Mailbox
    {
        $this->assertManage($companyId);
        $problems = [];
        if (($p = PublicHost::problem($d['imap_host'], $d['imap_port'], [993, 143])) !== null) {
            $problems['values.imap_host'] = $p;
        }
        if (($p = PublicHost::problem($d['smtp_host'], $d['smtp_port'], [465, 587])) !== null) {
            $problems['values.smtp_host'] = $p;
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
        try {
            $this->imap->open($d['imap_host'], $d['imap_port'], $d['address'], $d['password'])->close();
        } catch (MailboxNeedsReconnect) {
            throw new ProblemException(422, 'connection-failed', 'That didn’t connect', 'The incoming mail server didn’t accept that email address and password. For Gmail or Yahoo, use an app password.');
        } catch (\RuntimeException $e) {
            throw new ProblemException(422, 'connection-failed', 'That didn’t connect', $e->getMessage());
        }
        $smtpProblem = $this->smtp->problem($d['smtp_host'], $d['smtp_port'], $d['smtp_port'] === 465 ? 'ssl' : 'tls', $d['address'], $d['password']);
        if ($smtpProblem !== null) {
            throw new ProblemException(422, 'connection-failed', 'That didn’t connect', 'Email can come in, but replies can’t go out yet. '.$smtpProblem);
        }

        $address = strtolower($d['address']);
        $mailbox = $this->saveConnected($companyId, $d['name'], Mailbox::KIND_IMAP, $address, [
            'address' => $address, 'password' => $d['password'],
            'imap_host' => strtolower($d['imap_host']), 'imap_port' => $d['imap_port'],
            'smtp_host' => strtolower($d['smtp_host']), 'smtp_port' => $d['smtp_port'],
        ], $this->access->userId());
        SyncMailbox::dispatch($mailbox->group_id, $mailbox->company_id, $mailbox->id);

        return $mailbox;
    }

    /**
     * Connects a WhatsApp Business number (Cloud API). The token is checked
     * with Meta, and the account's webhooks are pointed at this workspace.
     */
    public function connectWhatsApp(?string $companyId, string $name, string $phoneNumberId, string $accountId, string $token): Mailbox
    {
        $this->assertManage($companyId);
        if (! $this->whatsapp->configured()) {
            throw new ProblemException(422, 'provider-unavailable', 'Not available yet', 'WhatsApp isn’t switched on for this workspace yet.');
        }
        $number = $this->whatsapp->describe($phoneNumberId, $token);
        $subscribed = $this->whatsapp->subscribe($accountId, $token, $this->links->api('whatsapp/webhook'));

        return DB::transaction(function () use ($companyId, $name, $phoneNumberId, $accountId, $token, $number, $subscribed): Mailbox {
            $mailbox = Mailbox::query()->where('kind', Mailbox::KIND_WHATSAPP)->where('external_id', $phoneNumberId)->first()
                ?? new Mailbox(['company_id' => $companyId, 'kind' => Mailbox::KIND_WHATSAPP, 'external_id' => $phoneNumberId, 'created_by' => $this->access->userId()]);
            if ($mailbox->exists && $mailbox->company_id !== $companyId) {
                throw new ProblemException(409, 'already-connected', 'Already connected', 'This WhatsApp number is already connected to another inbox in this workspace.');
            }
            $mailbox->fill([
                'name' => $name,
                'address' => $number['display'],
                'account_id' => $accountId,
                'credentials' => ['access_token' => $token],
                'status' => Mailbox::STATUS_ACTIVE,
                'last_error' => $subscribed ? null : 'Messages may not arrive yet: WhatsApp didn’t accept our delivery address. Check the app’s webhook settings in Meta.',
            ])->save();
            $this->audit->record('inbox.mailbox.connected', 'mailbox', $mailbox->id, $companyId, ['after' => ['name' => $name, 'kind' => 'whatsapp', 'number' => $number['display']]]);

            return $mailbox;
        });
    }

    /**
     * WhatsApp: which approved template tells clients about their job, and when.
     *
     * @param  array{template: string, language: string, when: string}|null  $jobUpdates
     */
    public function setJobUpdates(Mailbox $mailbox, ?array $jobUpdates): Mailbox
    {
        $this->assertManage($mailbox->company_id);
        if (! $mailbox->isWhatsApp()) {
            throw new ProblemException(422, 'not-whatsapp', 'Only for WhatsApp', 'Job updates by template are for WhatsApp numbers.');
        }
        $settings = $mailbox->settings;
        $settings['job_updates'] = $jobUpdates;
        $mailbox->forceFill(['settings' => $settings])->save();

        return $mailbox;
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

    /**
     * Gives a forwarding mailbox a new address and stops the old readable one (Sprint 57G).
     * Hard to guess adds six random letters and numbers (ekasi-it-solutions-k7m2qx@), so
     * spammers who guessed the old one can't reach it. Forwarding rules must be updated.
     */
    public function newAddress(Mailbox $mailbox, bool $hardToGuess): Mailbox
    {
        $this->assertManage($mailbox->company_id);
        if ($mailbox->kind !== Mailbox::KIND_FORWARDING || $mailbox->status === Mailbox::STATUS_DISCONNECTED) {
            throw new ProblemException(422, 'not-forwarding', 'Can’t change this address', 'Only our own forwarding addresses can be changed.');
        }
        $base = $this->base($mailbox->company_id);

        return DB::transaction(function () use ($mailbox, $hardToGuess, $base): Mailbox {
            $before = $mailbox->address;
            $label = $hardToGuess ? self::randomLabel() : null;
            $local = $this->addresses->freeLocal($base, $label);
            InboxRoute::query()->where('mailbox_id', $mailbox->id)->delete(); // the old addresses stop working
            $this->addresses->attach($mailbox, $local);
            $this->audit->record('inbox.mailbox.new_address', 'mailbox', $mailbox->id, $mailbox->company_id, ['before' => ['address' => $before], 'after' => ['address' => $mailbox->address, 'hard_to_guess' => $hardToGuess]]);

            return $mailbox;
        });
    }

    /** Six letters and numbers that are easy to read aloud (no 0/o, 1/l/i). */
    private static function randomLabel(): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < 6; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $out;
    }

    /** The web address a company's (or the group's) inbox addresses start with, so the edge finds the cell. */
    private function base(?string $companyId): string
    {
        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No workspace.');
        if ($companyId === null) {
            return $group->slug;
        }
        $host = (string) $this->organisations->companyHost($companyId);
        $suffix = '.'.config('uwh.platform_domain');

        return str_ends_with($host, $suffix) ? substr($host, 0, -strlen($suffix)) : ($group->companies[$companyId] ?? $group->slug);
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
