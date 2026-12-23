<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Jobs\DeliverWebhook;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierConnection;
use App\Modules\Purchasing\Models\WebhookDelivery;
use App\Modules\Purchasing\Notifications\ConnectionNews;
use App\Modules\Purchasing\Permissions;
use App\Support\Http\ProblemException;
use App\Support\Mail\DocumentEmail;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Suppliers connecting their own systems (Sprint 24D, ADR-0057). The company
 * approves each connection; the supplier sees their key and signing secret
 * once, in the portal. Staff never see them. Keys are stored as a hash.
 */
final readonly class SupplierConnections
{
    public function __construct(
        private PurchasingAccess $access,
        private Suppliers $suppliers,
        private SupplierPortal $portal,
        private People $people,
        private Organisations $organisations,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
        private CompanyMail $mail,
    ) {}

    // --- the company's side (Settings → Integrations) ---

    /** @return list<array<string, mixed>> */
    public function forCompany(string $companyId): array
    {
        $this->assertManage($companyId);
        $rows = SupplierConnection::query()->where('company_id', $companyId)->where('status', '!=', SupplierConnection::REVOKED)->orderByDesc('created_at')->get();
        $names = Supplier::query()->whereIn('id', $rows->pluck('supplier_id'))->pluck('name', 'id');

        return array_values($rows->map(fn (SupplierConnection $c): array => $this->present($c, (string) ($names[$c->supplier_id] ?? 'A supplier'), true))->all());
    }

    /**
     * Staff connect a supplier straight away (approved); the supplier gets a portal link to collect the key.
     *
     * @return array<string, mixed>
     */
    public function create(string $companyId, string $supplierId, ?string $webhookUrl, ?string $contactEmail): array
    {
        $this->assertManage($companyId);
        $supplier = Supplier::query()->find($supplierId) ?? throw $this->invalid('supplier_id', 'Pick a supplier from your list.');
        $this->assertUrl($webhookUrl);
        $this->assertNotConnected($companyId, $supplier->id);
        $c = SupplierConnection::query()->create(['company_id' => $companyId, 'supplier_id' => $supplier->id, 'status' => SupplierConnection::REQUESTED,
            'webhook_url' => $webhookUrl, 'contact_email' => $contactEmail, 'requested_via' => 'staff']);
        $this->activate($c, $supplier);

        return $this->present($c->refresh(), $supplier->name, true);
    }

    /** @return array<string, mixed> */
    public function approve(string $id): array
    {
        $c = $this->find($id);
        if ($c->status !== SupplierConnection::REQUESTED) {
            throw new ProblemException(409, 'conflict', 'Already decided', 'This connection was already approved or turned down.');
        }
        $supplier = Supplier::query()->findOrFail($c->supplier_id);
        $this->activate($c, $supplier);

        return $this->present($c->refresh(), $supplier->name, true);
    }

    /** @return array<string, mixed> */
    public function setStatus(string $id, string $status): array
    {
        $c = $this->find($id);
        $allowed = [SupplierConnection::PAUSED => [SupplierConnection::ACTIVE], SupplierConnection::ACTIVE => [SupplierConnection::PAUSED], SupplierConnection::REVOKED => [SupplierConnection::REQUESTED, SupplierConnection::ACTIVE, SupplierConnection::PAUSED]];
        if (! in_array($c->status, $allowed[$status] ?? [], true)) {
            throw new ProblemException(409, 'conflict', 'Can’t do that now', 'That connection can’t be changed that way.');
        }
        $c->fill(['status' => $status, 'paused_reason' => $status === SupplierConnection::PAUSED ? 'Paused by the company.' : null,
            'failures' => $status === SupplierConnection::ACTIVE ? 0 : $c->failures])->save();
        if ($status === SupplierConnection::REVOKED) {
            $c->fill(['key_hash' => null, 'reveal_enc' => null, 'secret_enc' => null, 'old_secret_enc' => null])->save();
        }
        $this->audit->record('purchasing.connection.'.$status, 'supplier_connection', $c->id, $c->company_id);
        $name = (string) Supplier::query()->whereKey($c->supplier_id)->value('name');

        return $this->present($c, $name, true);
    }

    /** @return list<array<string, mixed>> */
    public function deliveries(string $id): array
    {
        $c = $this->find($id);

        return array_values(WebhookDelivery::query()->where('connection_id', $c->id)->orderByDesc('created_at')->limit(50)->get()
            ->map(fn (WebhookDelivery $d): array => ['id' => $d->id, 'event' => $d->event, 'status' => $d->status, 'attempts' => $d->attempts,
                'last_code' => $d->last_code, 'last_error' => $d->last_error, 'created_at' => $d->created_at->toIso8601String(),
                'delivered_at' => $d->delivered_at?->toIso8601String()])->all());
    }

    public function resend(string $deliveryId): void
    {
        $d = WebhookDelivery::query()->find($deliveryId) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That update isn’t available.');
        $this->find($d->connection_id);
        $d->forceFill(['status' => 'pending'])->save();
        DeliverWebhook::dispatch($d->group_id, $d->id);
    }

    // --- the supplier's side (the portal) ---

    /** @return array<string, mixed> */
    public function forSupplier(string $token): array
    {
        return $this->portal->withLink($token, function (Supplier $s): array {
            $names = $this->organisations->companyNames();
            $rows = SupplierConnection::query()->where('supplier_id', $s->id)->where('status', '!=', SupplierConnection::REVOKED)->get();
            $connected = $rows->pluck('company_id')->all();

            return [
                'connections' => array_values($rows->map(fn (SupplierConnection $c): array => $this->present($c, $s->name, false) + ['company' => $names[$c->company_id] ?? ''])->all()),
                'companies' => array_values(array_map(fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? ''], array_values(array_diff(array_keys($names), $connected)))),
                'events' => Webhooks::EVENTS,
            ];
        });
    }

    /** @return array<string, mixed> */
    public function request(string $token, string $companyId, ?string $webhookUrl, ?string $contactEmail, string $name): array
    {
        $this->portal->withLink($token, function (Supplier $s) use ($companyId, $webhookUrl, $contactEmail, $name): void {
            if (! in_array($companyId, $this->organisations->companyIds(), true)) {
                throw $this->invalid('company_id', 'Pick a company.');
            }
            $this->assertUrl($webhookUrl);
            $this->assertNotConnected($companyId, $s->id);
            $c = SupplierConnection::query()->create(['company_id' => $companyId, 'supplier_id' => $s->id, 'status' => SupplierConnection::REQUESTED,
                'webhook_url' => $webhookUrl, 'contact_email' => $contactEmail, 'requested_via' => 'portal', 'requested_by' => mb_substr(trim($name), 0, 120) ?: null]);
            $this->audit->record('purchasing.connection.requested', 'supplier_connection', $c->id, $companyId, ['after' => ['supplier' => $s->name]]);
            $approvers = array_values(array_unique(array_merge($this->people->withRole('company_owner', $companyId), $this->people->withRole('company_admin', $companyId))));
            $this->people->notify($approvers, (new ConnectionNews($s->name, $this->webUrl($companyId, '/settings/integrations')))->withBrand($this->organisations->mailBrand($companyId)));
        });

        return $this->forSupplier($token);
    }

    /**
     * The key and signing secret, once. After this only the start of the key is shown.
     *
     * @return array{key: string, secret: string}
     */
    public function reveal(string $token, string $id): array
    {
        return $this->portal->withLink($token, function (Supplier $s) use ($id): array {
            $c = $this->supplierConnection($s, $id);
            if ($c->reveal_enc === null) {
                throw new ProblemException(410, 'gone', 'Already shown', 'Your key was already shown once. Make a new key if you lost it.');
            }
            /** @var array{key: string, secret: string} $both */
            $both = json_decode(Crypt::decryptString($c->reveal_enc), true, flags: JSON_THROW_ON_ERROR);
            $c->forceFill(['reveal_enc' => null])->save();
            $this->audit->record('purchasing.connection.key_shown', 'supplier_connection', $c->id, $c->company_id);

            return $both;
        });
    }

    /**
     * A new key (the old one stops at once) and a new signing secret (the old one still signs for 24 hours).
     *
     * @return array{key: string, secret: string}
     */
    public function rotate(string $token, string $id): array
    {
        return $this->portal->withLink($token, function (Supplier $s) use ($id): array {
            $c = $this->supplierConnection($s, $id);
            if (! in_array($c->status, [SupplierConnection::ACTIVE, SupplierConnection::PAUSED], true)) {
                throw new ProblemException(409, 'conflict', 'Not approved yet', 'The company hasn’t approved this connection yet.');
            }
            [$key, $secret] = $this->newKeys($c, true);
            $c->forceFill(['reveal_enc' => null])->save();
            $this->audit->record('purchasing.connection.rotated', 'supplier_connection', $c->id, $c->company_id);

            return ['key' => $key, 'secret' => $secret];
        });
    }

    /** @return array<string, mixed> */
    public function setWebhook(string $token, string $id, ?string $url): array
    {
        $this->portal->withLink($token, function (Supplier $s) use ($id, $url): void {
            $c = $this->supplierConnection($s, $id);
            $this->assertUrl($url);
            $c->fill(['webhook_url' => $url, 'failures' => 0])->save();
            $this->audit->record('purchasing.connection.webhook', 'supplier_connection', $c->id, $c->company_id);
        });

        return $this->forSupplier($token);
    }

    // --- the supplier's system (the API) ---

    /**
     * Runs `$work` for the supplier whose key this is. Every failure answers the same, so nothing is learnt from guessing.
     *
     * @template T
     *
     * @param  \Closure(Supplier, SupplierConnection): T  $work
     * @return T
     */
    public function withKey(?string $bearer, \Closure $work): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');

        return $this->tenancy->run(new TenantContext($context->groupId, $this->organisations->companyIds()), function () use ($bearer, $work): mixed {
            $c = is_string($bearer) && str_starts_with($bearer, 'uwh_sk_') && strlen($bearer) <= 80
                ? SupplierConnection::query()->where('key_hash', hash('sha256', $bearer))->first() : null;
            $s = $c !== null && $c->status === SupplierConnection::ACTIVE ? Supplier::query()->find($c->supplier_id) : null;
            if ($c === null || ! $s instanceof Supplier || $s->archived || ! hash_equals((string) $c->key_hash, hash('sha256', (string) $bearer))) {
                throw new ProblemException(401, 'unauthorised', 'Not signed in', 'That key isn’t valid. Check it, or make a new one in your supplier portal.');
            }
            if ($c->last_used_at === null || $c->last_used_at->lt(Carbon::now()->subMinutes(5))) {
                $c->forceFill(['last_used_at' => Carbon::now()])->save();
            }

            return $work($s, $c);
        });
    }

    // --- helpers ---

    private function activate(SupplierConnection $c, Supplier $s): void
    {
        $this->newKeys($c, false);
        $c->forceFill(['status' => SupplierConnection::ACTIVE, 'decided_by' => $this->access->userId(), 'decided_at' => Carbon::now()])->save();
        $this->audit->record('purchasing.connection.approved', 'supplier_connection', $c->id, $c->company_id, ['after' => ['supplier' => $s->name]]);
        $to = $c->contact_email ?? $s->email;
        if ($to !== null) {
            $company = $this->organisations->companyNames()[$c->company_id] ?? 'The company';
            $this->mail->mailer($c->company_id)->to($to)->send(new DocumentEmail('connection', "{$company} approved your system connection", $company, 'Connection',
                $s->contact_name ?? $s->name, ['Your system can now receive orders from '.$company.' and send answers and invoices back.', 'Open your supplier portal to see your key and signing secret. They’re shown once.'],
                null, 'Get my key', $this->suppliers->portalUrl($s, $to, $c->company_id, '#connect'), '#0F766E', null, $this->mail->from($c->company_id)));
        }
    }

    /** @return array{0: string, 1: string} */
    private function newKeys(SupplierConnection $c, bool $keepOldSecret): array
    {
        $key = 'uwh_sk_'.Str::random(40);
        $secret = 'whsec_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $c->forceFill([
            'key_prefix' => substr($key, 0, 14), 'key_hash' => hash('sha256', $key),
            'reveal_enc' => Crypt::encryptString((string) json_encode(['key' => $key, 'secret' => $secret])),
            'old_secret_enc' => $keepOldSecret ? $c->secret_enc : null, 'old_secret_until' => $keepOldSecret && $c->secret_enc !== null ? Carbon::now()->addDay() : null,
            'secret_enc' => Crypt::encryptString($secret),
        ])->save();

        return [$key, $secret];
    }

    /** @return array<string, mixed> */
    private function present(SupplierConnection $c, string $supplierName, bool $company): array
    {
        $recent = WebhookDelivery::query()->where('connection_id', $c->id)->orderByDesc('created_at')->limit(1)->first();

        return [
            'id' => $c->id, 'company_id' => $c->company_id, 'supplier' => ['id' => $c->supplier_id, 'name' => $supplierName], 'status' => $c->status,
            'webhook_url' => $c->webhook_url, 'contact_email' => $c->contact_email, 'requested_via' => $c->requested_via, 'requested_by' => $c->requested_by,
            'key_prefix' => $c->key_prefix, 'key_waiting' => ! $company && $c->reveal_enc !== null, 'last_used_at' => $c->last_used_at?->toIso8601String(),
            'failures' => $c->failures, 'paused_reason' => $c->paused_reason, 'created_at' => $c->created_at->toIso8601String(), 'decided_at' => $c->decided_at?->toIso8601String(),
            'last_update' => $recent !== null ? ['event' => $recent->event, 'status' => $recent->status, 'at' => $recent->created_at->toIso8601String()] : null,
        ];
    }

    private function find(string $id): SupplierConnection
    {
        $c = SupplierConnection::query()->find($id);
        if (! $c instanceof SupplierConnection) {
            throw new ProblemException(404, 'not_found', 'Not found', 'That connection isn’t available.');
        }
        $this->assertManage($c->company_id);

        return $c;
    }

    private function supplierConnection(Supplier $s, string $id): SupplierConnection
    {
        $c = SupplierConnection::query()->where('supplier_id', $s->id)->where('status', '!=', SupplierConnection::REVOKED)->find($id);

        return $c instanceof SupplierConnection ? $c : throw new ProblemException(404, 'not_found', 'Not found', 'That connection isn’t available.');
    }

    private function assertManage(string $companyId): void
    {
        $this->access->assert(Permissions::SUPPLIERS, $companyId, 'You can’t manage supplier connections for this company.');
    }

    private function assertUrl(?string $url): void
    {
        if ($url !== null && ($p = Webhooks::urlProblem($url)) !== null) {
            throw $this->invalid('webhook_url', $p);
        }
    }

    private function assertNotConnected(string $companyId, string $supplierId): void
    {
        if (SupplierConnection::query()->where('company_id', $companyId)->where('supplier_id', $supplierId)->where('status', '!=', SupplierConnection::REVOKED)->exists()) {
            throw new ProblemException(409, 'conflict', 'Already connected', 'This supplier already has a connection with this company.');
        }
    }

    private function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }

    private function webUrl(string $companyId, string $path): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }
}
