<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Sync;

use App\Modules\Accounting\Models\SyncConnection;
use App\Modules\Accounting\Models\SyncIssue;
use App\Modules\Accounting\Models\SyncLink;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Integrations\Contracts\IntegrationConnections;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Two-way sync with another accounting system (Sprint 36A, ADR-0099).
 *
 * Invoices, credit notes and payments made here are sent there; invoices and
 * payments made there are brought here. Every record that exists on both
 * sides has a link, so nothing is sent or brought twice, and a record that was
 * already captured in both before syncing (same number and total, or the same
 * payment amount on a linked invoice) is matched rather than copied.
 *
 * @phpstan-import-type Keys from AccountingProvider
 * @phpstan-import-type RemoteInvoice from AccountingProvider
 * @phpstan-import-type RemotePayment from AccountingProvider
 *
 * @phpstan-type Result array{sent_invoices: int, sent_payments: int, brought_invoices: int, brought_payments: int, matched: int, issues: int}
 */
final readonly class AccountingSync
{
    /** How often the scheduler syncs each company. */
    public const EVERY_MINUTES = 30;

    /** Most documents sent in one run (the other systems limit calls per minute); the rest go next time. */
    private const MAX_SENDS = 40;

    private const MAX_PAGES = 10;

    public function __construct(
        private SyncProviders $providers,
        private IntegrationConnections $connections,
        private SalesDocuments $sales,
        private AuditTrail $audit,
    ) {}

    public function connection(string $companyId): ?SyncConnection
    {
        return SyncConnection::query()->where('company_id', $companyId)->first();
    }

    /** @return list<array{key: string, name: string, keys_connected: bool, sign_in: string}> */
    public function available(string $companyId): array
    {
        return array_values(array_map(fn (AccountingProvider $p): array => ['key' => $p->key(), 'name' => $p->name(),
            'keys_connected' => $this->connections->for($companyId, $p->key()) !== null, 'sign_in' => $p->usesSignInPage() ? 'page' : 'login'], $this->providers->all()));
    }

    /** The address to send the person to, to sign in to the other system. */
    public function connectUrl(string $companyId, string $provider, string $redirectUri, string $userId): string
    {
        $p = $this->providers->get($provider);
        $existing = $this->connection($companyId);
        if ($existing !== null && $existing->provider !== $provider) {
            throw new ProblemException(409, 'sync-other', 'Already syncing with '.$this->providers->get($existing->provider)->name(),
                'This company syncs with '.$this->providers->get($existing->provider)->name().'. Disconnect it first.');
        }
        $keys = $this->keys($companyId, $p);
        $state = Str::random(40);
        $verifier = Str::random(64);
        Cache::put('acc-sync:'.$state, ['company_id' => $companyId, 'provider' => $provider, 'verifier' => $verifier, 'user' => $userId, 'redirect' => $redirectUri], now()->addMinutes(15));

        return $p->authorizeUrl($keys, $redirectUri, $state, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
    }

    /**
     * Finish signing in: keep the refresh token and pick the organisation (by itself when there is only one).
     *
     * @return array{connection: SyncConnection, organisations: list<array{id: string, name: string}>}
     */
    public function complete(string $code, string $state, string $userId, ?string $realmId = null): array
    {
        /** @var array{company_id: string, provider: string, verifier: string, user: string, redirect: string}|null $pending */
        $pending = Cache::pull('acc-sync:'.$state);
        if ($pending === null || $pending['user'] !== $userId) {
            throw new ProblemException(422, 'sync-expired', 'That took too long', 'Start again with “Connect”.');
        }
        $p = $this->providers->get($pending['provider']);
        $keys = $this->keys($pending['company_id'], $p);
        $tokens = $p->exchange($keys, $code, $pending['redirect'], $pending['verifier']);

        return $this->finishSignIn($pending['company_id'], $p, $tokens['refresh_token'], new SyncSession($tokens['access_token'], $realmId ?? '', $keys), $userId);
    }

    /**
     * Connect with a username and password, for systems without a sign-in page (Sage Business Cloud Accounting in South Africa).
     *
     * @return array{connection: SyncConnection, organisations: list<array{id: string, name: string}>}
     */
    public function login(string $companyId, string $provider, string $username, string $password, string $userId): array
    {
        $p = $this->providers->get($provider);
        if ($p->usesSignInPage()) {
            throw new ProblemException(422, 'sync-sign-in-page', 'Sign in on '.$p->name().'’s page', $p->name().' is connected by signing in on its own page.');
        }
        $existing = $this->connection($companyId);
        if ($existing !== null && $existing->provider !== $provider) {
            throw new ProblemException(409, 'sync-other', 'Already syncing with '.$this->providers->get($existing->provider)->name(),
                'This company syncs with '.$this->providers->get($existing->provider)->name().'. Disconnect it first.');
        }
        $keys = $this->keys($companyId, $p);
        $stored = $p->login($keys, $username, $password);

        return $this->finishSignIn($companyId, $p, $stored, new SyncSession($stored, '', $keys), $userId);
    }

    /**
     * Keep the sign-in and pick the organisation (by itself when there is only one, or the one already chosen).
     *
     * @return array{connection: SyncConnection, organisations: list<array{id: string, name: string}>}
     */
    private function finishSignIn(string $companyId, AccountingProvider $p, string $refreshToken, SyncSession $session, string $userId): array
    {
        $organisations = $p->organisations($session);
        if ($organisations === []) {
            throw new ProblemException(422, 'sync-no-organisation', 'No organisation was shared', 'Sign in again and tick the organisation for this company.');
        }
        $existing = $this->connection($companyId);
        $one = count($organisations) === 1 ? $organisations[0] : null;
        $keep = $existing !== null && $existing->tenant_id !== null && in_array($existing->tenant_id, array_column($organisations, 'id'), true);
        $connection = SyncConnection::query()->updateOrCreate(['company_id' => $companyId], [
            'provider' => $p->key(), 'refresh_token' => $refreshToken, 'connected_by' => $userId, 'last_error' => null,
            'tenant_id' => $keep ? $existing->tenant_id : $one['id'] ?? null,
            'tenant_name' => $keep ? $existing->tenant_name : $one['name'] ?? null,
            'status' => $keep ? ($existing->start_on !== null ? 'connected' : 'setup') : ($one !== null ? 'setup' : 'choose'),
        ]);
        $this->audit->record('accounting.sync.connected', 'company', $connection->company_id, changes: ['after' => ['provider' => $p->key()]], companyId: $connection->company_id);
        if ($connection->status === 'connected') {
            $this->schedule($connection, now());
        }

        return ['connection' => $connection, 'organisations' => $one === null && ! $keep ? $organisations : []];
    }

    /** @return list<array{id: string, name: string}> */
    public function organisations(SyncConnection $connection): array
    {
        return $this->providers->get($connection->provider)->organisations($this->session($connection));
    }

    public function choose(SyncConnection $connection, string $tenantId): SyncConnection
    {
        $match = array_values(array_filter($this->organisations($connection), static fn (array $o): bool => $o['id'] === $tenantId));
        if ($match === []) {
            throw new ProblemException(422, 'validation', 'Choose an organisation', 'Choose one of the organisations you shared.');
        }
        $connection->update(['tenant_id' => $match[0]['id'], 'tenant_name' => $match[0]['name'], 'status' => $connection->start_on !== null ? 'connected' : 'setup']);

        return $connection;
    }

    /** @return array{sales: list<array{code: string, name: string}>, bank: list<array{id: string, name: string}>} */
    public function accounts(SyncConnection $connection): array
    {
        return $this->providers->get($connection->provider)->accounts($this->session($connection));
    }

    /**
     * What syncs: from which date, which way, and the accounts to use there.
     *
     * @param  array{start_on: string, send: bool, bring: bool, sales_account: string|null, bank_account: string|null, bank_account_name: string|null}  $settings
     */
    public function configure(SyncConnection $connection, array $settings): SyncConnection
    {
        if ($connection->tenant_id === null) {
            throw new ProblemException(409, 'sync-choose', 'Choose the organisation first', 'Choose which organisation this company is.');
        }
        if ($settings['send'] && ($settings['sales_account'] === null || $settings['bank_account'] === null)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose the income account and the bank account to use for what’s sent.');
        }
        $before = $connection->only(['start_on', 'send', 'bring', 'sales_account', 'bank_account']);
        $taxCodes = $settings['send'] ? $this->providers->get($connection->provider)->taxCodes($this->session($connection)) : $connection->tax_codes;
        $connection->update([...$settings, 'tax_codes' => $taxCodes, 'status' => 'connected']);
        $this->audit->record('accounting.sync.configured', 'company', $connection->company_id, changes: ['before' => $before, 'after' => $connection->only(['start_on', 'send', 'bring', 'sales_account', 'bank_account'])], companyId: $connection->company_id);
        $this->schedule($connection, now());

        return $connection;
    }

    /**
     * Sync now: bring what changed there, then send what's new here.
     *
     * @return Result
     */
    public function run(SyncConnection $connection): array
    {
        if ($connection->status !== 'connected' || $connection->tenant_id === null || $connection->start_on === null) {
            throw new ProblemException(409, 'sync-not-ready', 'Finish setting up first', 'Choose what syncs before the first sync.');
        }
        $lock = Cache::lock('acc-sync-run:'.$connection->id, 300);
        if (! $lock->get()) {
            throw new ProblemException(409, 'sync-running', 'Already syncing', 'A sync is already running. It’ll be done in a moment.');
        }
        try {
            $p = $this->providers->get($connection->provider);
            try {
                $session = $this->session($connection);
            } catch (ProblemException $e) {
                $connection->update(['status' => $e->status === 401 ? 'reconnect' : $connection->status, 'last_error' => mb_substr($e->detail, 0, 300)]);
                throw $e;
            }
            $result = ['sent_invoices' => 0, 'sent_payments' => 0, 'brought_invoices' => 0, 'brought_payments' => 0, 'matched' => 0, 'issues' => 0];
            try {
                if ($connection->bring) {
                    $this->bringInvoices($connection, $p, $session, $result);
                    $this->bringPayments($connection, $p, $session, $result);
                }
                if ($connection->send) {
                    $this->sendDocuments($connection, $p, $session, $result);
                    $this->sendPayments($connection, $p, $session, $result);
                }
            } catch (ProblemException $e) {
                $connection->update(['status' => $e->status === 401 ? 'reconnect' : $connection->status, 'last_error' => mb_substr($e->detail, 0, 300)]);
                $this->schedule($connection, now()->addMinutes($e->status === 429 ? 5 : self::EVERY_MINUTES));
                throw $e;
            }
            $connection->update(['last_synced_at' => Carbon::now(), 'last_error' => null]);
            $this->schedule($connection, now()->addMinutes(self::EVERY_MINUTES));

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * The sync at a glance: the connection, counts, recent activity and anything to look at.
     *
     * @return array<string, mixed>
     */
    public function status(string $companyId): array
    {
        $c = $this->connection($companyId);
        $counts = ['sent_invoices' => 0, 'sent_payments' => 0, 'brought_invoices' => 0, 'brought_payments' => 0, 'matched' => 0];
        if ($c !== null) {
            foreach (SyncLink::query()->where('company_id', $companyId)->where('provider', $c->provider)->where('kind', '!=', 'contact')
                ->groupBy('kind', 'origin')->selectRaw('kind, origin, count(*) as n')->get() as $row) {
                $n = (int) $row->getAttribute('n');
                $doc = $row->getAttribute('kind') !== 'payment';
                match ($row->getAttribute('origin')) {
                    'here' => $counts[$doc ? 'sent_invoices' : 'sent_payments'] += $n,
                    'there' => $counts[$doc ? 'brought_invoices' : 'brought_payments'] += $n,
                    default => $counts['matched'] += $n,
                };
            }
        }

        return [
            'available' => $this->available($companyId),
            'connection' => $c === null ? null : [
                'provider' => $c->provider, 'provider_name' => $this->providers->get($c->provider)->name(), 'organisation' => $c->tenant_name, 'status' => $c->status,
                'start_on' => $c->start_on?->toDateString(), 'send' => $c->send, 'bring' => $c->bring, 'sales_account' => $c->sales_account,
                'bank_account' => $c->bank_account, 'bank_account_name' => $c->bank_account_name,
                'last_synced_at' => $c->last_synced_at?->toIso8601String(), 'last_error' => $c->last_error,
                'next_sync_at' => $c->status === 'connected' ? self::nextRun($c->id) : null,
            ],
            'counts' => $counts,
            'activity' => $c === null ? [] : array_values(SyncLink::query()->where('company_id', $companyId)->where('provider', $c->provider)->where('kind', '!=', 'contact')
                ->orderByDesc('synced_at')->limit(15)->get()->map(static fn (SyncLink $l): array => ['kind' => $l->kind, 'origin' => $l->origin, 'label' => $l->label,
                    'amount_minor' => $l->amount_minor, 'at' => $l->synced_at->toIso8601String()])->all()),
            'issues' => array_values(SyncIssue::query()->where('company_id', $companyId)->whereNull('resolved_at')->orderByDesc('created_at')->limit(50)->get()
                ->map(static fn (SyncIssue $i): array => ['id' => $i->id, 'kind' => $i->kind, 'label' => $i->label, 'message' => $i->message, 'at' => $i->created_at->toIso8601String()])->all()),
        ];
    }

    public function dismiss(SyncIssue $issue): void
    {
        $issue->update(['resolved_at' => Carbon::now()]);
        $this->audit->record('accounting.sync.issue_dismissed', 'sync_issue', $issue->id, companyId: $issue->company_id);
    }

    /** Stop syncing. The links stay, so connecting again never copies anything twice. */
    public function disconnect(SyncConnection $connection): void
    {
        DB::table('acc_sync_runs')->where('connection_id', $connection->id)->delete();
        $this->audit->record('accounting.sync.disconnected', 'company', $connection->company_id, changes: ['before' => ['provider' => $connection->provider]], companyId: $connection->company_id);
        $connection->delete();
    }

    /** @param  Result  $result */
    private function bringInvoices(SyncConnection $c, AccountingProvider $p, SyncSession $session, array &$result): void
    {
        $started = CarbonImmutable::now();
        $startOn = (string) $c->start_on?->toDateString();
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $invoices = $p->invoices($session, $c->invoices_pulled_at, $page);
            if ($invoices === []) {
                break;
            }
            foreach ($invoices as $r) {
                $link = $this->linkByRemote($c, 'invoice', $r['id']);
                if ($link !== null) {
                    if ($r['status'] === 'void') {
                        $this->issue($c, 'voided_there', 'void:'.$r['id'], $r['number'], 'Voided in '.$p->name().'. If nothing is owed any more, make a credit note for it here.', $result);
                    }

                    continue;
                }
                if (! in_array($r['status'], ['open', 'paid'], true) || $r['date'] < $startOn || $r['lines'] === []) {
                    continue;
                }
                $same = $this->sales->issuedWithNumber($c->company_id, $r['number'], $r['total_minor']);
                if ($same !== null && $this->linkByLocal($c, 'invoice', $same) === null) {
                    $this->link($c, 'invoice', $same, $r['id'], 'both', $r['number'], $r['total_minor']);
                    $result['matched']++;

                    continue;
                }
                $id = $this->sales->importInvoice($c->company_id, ['number' => $r['number'] !== '' ? $r['number'] : $p->name().' invoice', 'issued_on' => $r['date'], 'due_on' => $r['due_date'],
                    'client_name' => $r['contact_name'], 'client_email' => $r['contact_email'], 'reference' => $r['reference'], 'source' => $p->name(), 'lines' => $r['lines']]);
                $this->link($c, 'invoice', $id, $r['id'], 'there', $r['number'], $r['total_minor']);
                $result['brought_invoices']++;
            }
        }
        $c->update(['invoices_pulled_at' => $started->subMinute()]);
    }

    /** @param  Result  $result */
    private function bringPayments(SyncConnection $c, AccountingProvider $p, SyncSession $session, array &$result): void
    {
        $started = CarbonImmutable::now();
        $startOn = (string) $c->start_on?->toDateString();
        $local = null;
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $payments = $p->payments($session, $c->payments_pulled_at, $page);
            if ($payments === []) {
                break;
            }
            foreach ($payments as $r) {
                $link = $this->linkByRemote($c, 'payment', $r['id']);
                if ($link !== null || $r['deleted']) {
                    if ($link !== null && $r['deleted']) {
                        $this->issue($c, 'payment_deleted_there', 'payment:'.$r['id'], (string) $link->label, 'A payment of '.self::rand($r['amount_minor']).' was removed in '.$p->name().'. If it really wasn’t received, remove it here too.', $result);
                    }

                    continue;
                }
                $invoice = $this->linkByRemote($c, 'invoice', $r['invoice_id']);
                if ($invoice === null || $r['date'] < $startOn) {
                    continue;
                }
                // Already captured here? The same amount on the same invoice, not yet linked.
                $local ??= $this->sales->paymentsSince($c->company_id, $startOn);
                $linked = SyncLink::query()->where('company_id', $c->company_id)->where('provider', $c->provider)->where('kind', 'payment')
                    ->whereIn('local_id', array_column($local, 'id'))->pluck('local_id')->all();
                $twin = array_values(array_filter($local, static fn (array $l): bool => $l['invoice_id'] === $invoice->local_id && $l['amount_minor'] === $r['amount_minor'] && ! in_array($l['id'], $linked, true)));
                if ($twin !== []) {
                    $this->link($c, 'payment', $twin[0]['id'], $r['id'], 'both', $invoice->label, $r['amount_minor']);
                    $result['matched']++;

                    continue;
                }
                $owed = $this->sales->owed($invoice->local_id);
                if ($owed < $r['amount_minor']) {
                    $this->issue($c, 'payment_too_much', 'payment:'.$r['id'], (string) $invoice->label, $p->name().' has a payment of '.self::rand($r['amount_minor']).' but only '.self::rand($owed).' is owed here. Check the payments on both sides.', $result);

                    continue;
                }
                $id = $this->sales->recordSyncedPayment($invoice->local_id, $r['amount_minor'], $r['date'], $r['reference'], $p->name());
                if ($id !== null) {
                    $this->link($c, 'payment', $id, $r['id'], 'there', $invoice->label, $r['amount_minor']);
                    $result['brought_payments']++;
                    $local = null;
                }
            }
        }
        $c->update(['payments_pulled_at' => $started->subMinute()]);
    }

    /** @param  Result  $result */
    private function sendDocuments(SyncConnection $c, AccountingProvider $p, SyncSession $session, array &$result): void
    {
        $ids = $this->sales->issuedSince($c->company_id, (string) $c->start_on?->toDateString());
        $linked = SyncLink::query()->where('company_id', $c->company_id)->where('provider', $c->provider)->whereIn('kind', ['invoice', 'credit_note'])
            ->whereIn('local_id', $ids)->pluck('local_id')->all();
        $sent = 0;
        foreach (array_diff($ids, $linked) as $id) {
            if ($sent >= self::MAX_SENDS) {
                break;
            }
            $doc = $this->sales->document($id);
            if ($doc === null) {
                continue;
            }
            $credit = $doc['kind'] === 'credit_note';
            $total = abs($doc['total_minor']);
            try {
                if (! $credit && ($same = $p->findInvoice($session, $doc['number'], $total)) !== null && $this->linkByRemote($c, 'invoice', $same) === null) {
                    $this->link($c, 'invoice', $id, $same, 'both', $doc['number'], $total);
                    $result['matched']++;

                    continue;
                }
                $contact = $this->contact($c, $p, $session, $doc['client_id'], $doc['client'] ?? 'Customer');
                $out = ['number' => $doc['number'], 'date' => $doc['issued_on'], 'due_date' => $doc['due_on'], 'contact_id' => $contact, 'reference' => null,
                    'lines' => array_map(static fn (array $l): array => ['description' => $l['description'], 'net_minor' => abs($l['net_minor']), 'vat_minor' => abs($l['vat_minor']),
                        'vat_code' => $l['vat_minor'] !== 0 ? 'standard' : 'zero'], $doc['lines'])];
                $setup = ['sales_account' => (string) $c->sales_account, 'tax_codes' => $c->tax_codes ?? $p->taxCodes($session)];
                $remote = $credit ? $p->createCreditNote($session, $out, $setup, 'uwh-'.$id) : $p->createInvoice($session, $out, $setup, 'uwh-'.$id);
                $this->link($c, $credit ? 'credit_note' : 'invoice', $id, $remote, 'here', $doc['number'], $total);
                $this->resolve($c, 'send:'.$id);
                $result['sent_invoices']++;
                $sent++;
            } catch (SyncRefused $e) {
                $this->issue($c, 'send_failed', 'send:'.$id, $doc['number'], $p->name().' didn’t take it: '.mb_substr($e->getMessage(), 0, 300), $result);
            }
        }
    }

    /** @param  Result  $result */
    private function sendPayments(SyncConnection $c, AccountingProvider $p, SyncSession $session, array &$result): void
    {
        $payments = $this->sales->paymentsSince($c->company_id, (string) $c->start_on?->toDateString());
        $linked = SyncLink::query()->where('company_id', $c->company_id)->where('provider', $c->provider)->where('kind', 'payment')
            ->whereIn('local_id', array_column($payments, 'id'))->pluck('local_id')->all();
        $sent = 0;
        foreach ($payments as $pay) {
            if (in_array($pay['id'], $linked, true) || $sent >= self::MAX_SENDS) {
                continue;
            }
            $invoice = $this->linkByLocal($c, 'invoice', $pay['invoice_id']);
            if ($invoice === null) {
                continue;
            }
            try {
                $remote = $p->createPayment($session, $invoice->remote_id, (string) $c->bank_account, $pay['amount_minor'], $pay['received_on'], $pay['invoice_number'], 'uwh-pay-'.$pay['id']);
                $this->link($c, 'payment', $pay['id'], $remote, 'here', $invoice->label, $pay['amount_minor']);
                $this->resolve($c, 'send-payment:'.$pay['id']);
                $result['sent_payments']++;
                $sent++;
            } catch (SyncRefused $e) {
                $this->issue($c, 'send_failed', 'send-payment:'.$pay['id'], (string) $invoice->label, 'A payment of '.self::rand($pay['amount_minor']).' wasn’t taken by '.$p->name().': '.mb_substr($e->getMessage(), 0, 300), $result);
            }
        }
    }

    private function contact(SyncConnection $c, AccountingProvider $p, SyncSession $session, ?string $clientId, string $name): string
    {
        $key = $clientId ?? 'name:'.hash('sha256', mb_strtolower(trim($name)));
        $link = $this->linkByLocal($c, 'contact', $key);
        if ($link !== null) {
            return $link->remote_id;
        }
        $remote = $p->contact($session, $name, null);
        $existing = $this->linkByRemote($c, 'contact', $remote);

        return $existing !== null ? $existing->remote_id : $this->link($c, 'contact', $key, $remote, 'here', $name, null)->remote_id;
    }

    private function link(SyncConnection $c, string $kind, string $localId, string $remoteId, string $origin, ?string $label, ?int $amount): SyncLink
    {
        return SyncLink::query()->create(['company_id' => $c->company_id, 'provider' => $c->provider, 'kind' => $kind, 'local_id' => $localId, 'remote_id' => $remoteId,
            'origin' => $origin, 'label' => $label !== null ? mb_substr($label, 0, 200) : null, 'amount_minor' => $amount, 'synced_at' => Carbon::now()]);
    }

    private function linkByRemote(SyncConnection $c, string $kind, string $remoteId): ?SyncLink
    {
        return SyncLink::query()->where('company_id', $c->company_id)->where('provider', $c->provider)->where('kind', $kind)->where('remote_id', $remoteId)->first();
    }

    private function linkByLocal(SyncConnection $c, string $kind, string $localId): ?SyncLink
    {
        return SyncLink::query()->where('company_id', $c->company_id)->where('provider', $c->provider)->where('kind', $kind)->where('local_id', $localId)->first();
    }

    /** @param  Result  $result */
    private function issue(SyncConnection $c, string $kind, string $key, string $label, string $message, array &$result): void
    {
        $issue = SyncIssue::query()->where('company_id', $c->company_id)->where('key', $key)->first();
        if ($issue !== null && $issue->resolved_at !== null && $issue->message === $message) {
            return; // dismissed; don't raise it again
        }
        SyncIssue::query()->updateOrCreate(['company_id' => $c->company_id, 'key' => $key], ['provider' => $c->provider, 'kind' => $kind, 'label' => mb_substr($label, 0, 200),
            'message' => mb_substr($message, 0, 500), 'resolved_at' => null]);
        $result['issues']++;
    }

    private function resolve(SyncConnection $c, string $key): void
    {
        SyncIssue::query()->where('company_id', $c->company_id)->where('key', $key)->whereNull('resolved_at')->update(['resolved_at' => Carbon::now()]);
    }

    /** A fresh session for moving over (Sprint 36C); the connection must have its organisation. */
    public function sessionFor(SyncConnection $connection): SyncSession
    {
        if ($connection->tenant_id === null) {
            throw new ProblemException(409, 'sync-choose', 'Choose the organisation first', 'Choose which organisation this company is.');
        }

        return $this->session($connection);
    }

    /** A fresh session: the refresh token is swapped for a new pair (refresh tokens are used once). */
    private function session(SyncConnection $connection): SyncSession
    {
        $p = $this->providers->get($connection->provider);
        $keys = $this->keys($connection->company_id, $p);
        $tokens = $p->refresh($keys, $connection->refresh_token);
        if ($tokens['refresh_token'] !== $connection->refresh_token) {
            $connection->update(['refresh_token' => $tokens['refresh_token']]);
        }

        return new SyncSession($tokens['access_token'], (string) $connection->tenant_id, $keys);
    }

    /** @return Keys */
    private function keys(string $companyId, AccountingProvider $p): array
    {
        $connection = $this->connections->for($companyId, $p->key());
        $credentials = $connection['credentials'] ?? [];
        if ($connection === null || (! isset($credentials['client_id']) && ! isset($credentials['api_key']))) {
            throw new ProblemException(409, 'sync-keys', $p->name().' isn’t connected yet', 'Connect '.$p->name().' under Integrations → Accounting software first.');
        }

        // Sage (South Africa) uses one API key; the others an app's client ID and secret.
        return ['client_id' => (string) ($credentials['client_id'] ?? $credentials['api_key'] ?? ''), 'client_secret' => (string) ($credentials['client_secret'] ?? '')];
    }

    private function schedule(SyncConnection $connection, \DateTimeInterface $at): void
    {
        DB::table('acc_sync_runs')->upsert([['connection_id' => $connection->id, 'group_id' => $connection->group_id, 'next_run_at' => $at]], ['connection_id'], ['next_run_at']);
    }

    private static function nextRun(string $connectionId): ?string
    {
        $at = DB::table('acc_sync_runs')->where('connection_id', $connectionId)->value('next_run_at');

        return is_string($at) ? CarbonImmutable::parse($at)->toIso8601String() : null;
    }

    private static function rand(int $minor): string
    {
        return 'R '.number_format($minor / 100, 2, '.', ' ');
    }
}
