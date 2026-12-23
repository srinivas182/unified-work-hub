<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierBankAccount;
use App\Modules\Purchasing\Models\SupplierDocument;
use App\Modules\Purchasing\Models\SupplierLink;
use App\Modules\Purchasing\Permissions;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Suppliers shared by the whole group (Sprint 23B, ADR-0051): one record for
 * Builders Warehouse whether Ekasi or Julocode buys from them, with their
 * documents and when those run out. Anyone allowed to manage suppliers in
 * any company of the group can keep the record up to date; every change is
 * in the audit log.
 */
final readonly class Suppliers
{
    public const DOCUMENT_KINDS = ['bbbee', 'tax_clearance', 'company_registration', 'bank_letter', 'other'];

    public const LINK_DAYS = 90;

    /** A document "runs out soon" this many days before it expires. */
    public const SOON_DAYS = 30;

    public function __construct(
        private Access $access,
        private PurchasingAccess $purchasing,
        private Organisations $organisations,
        private AuditTrail $audit,
        private FilesystemManager $files,
        private TenantContextManager $tenancy,
    ) {}

    public function canSee(): bool
    {
        return $this->companiesWhere([Permissions::VIEW, Permissions::ORDER, Permissions::SUPPLIERS]) !== [];
    }

    public function canManage(): bool
    {
        return $this->companiesWhere([Permissions::SUPPLIERS]) !== [];
    }

    /** @return array{suppliers: list<array<string, mixed>>, can_manage: bool} */
    public function list(?string $q, ?string $companyId, bool $archived): array
    {
        $this->assertSee();
        $query = Supplier::query()->where('archived', $archived)->orderBy('name');
        if ($q !== null && trim($q) !== '') {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($q))).'%';
            $query->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$term])->orWhereRaw('lower(coalesce(email, \'\')) like ?', [$term])->orWhere('vat_number', 'like', $term));
        }
        if ($companyId !== null) {
            $query->whereJsonContains('company_ids', $companyId);
        }
        $rows = $query->limit(300)->get();
        $docs = SupplierDocument::query()->whereIn('supplier_id', $rows->modelKeys())->get()->groupBy('supplier_id');
        $since = Carbon::now()->subYear();
        $orders = PurchaseOrder::query()->whereIn('supplier_id', $rows->modelKeys())->whereNotIn('status', [PurchaseOrder::DRAFT, PurchaseOrder::CANCELLED])
            ->get(['supplier_id', 'status', 'total_minor', 'sent_at'])->groupBy('supplier_id');
        $names = $this->organisations->companyNames();
        $pendingBank = SupplierBankAccount::query()->whereIn('supplier_id', $rows->modelKeys())->where('status', SupplierBankAccount::PENDING)->pluck('supplier_id')->flip()->all();

        return ['suppliers' => array_values($rows->map(function (Supplier $s) use ($docs, $orders, $since, $names, $pendingBank): array {
            $mine = $orders->get($s->id) ?? collect();

            return $this->row($s) + [
                'companies' => array_values(array_filter(array_map(fn (string $id): ?string => $names[$id] ?? null, $s->company_ids))),
                'open_orders' => $mine->whereIn('status', PurchaseOrders::OPEN)->count(),
                'spend_12m_minor' => (int) $mine->filter(fn (PurchaseOrder $o): bool => $o->sent_at !== null && $o->sent_at->greaterThanOrEqualTo($since))->sum('total_minor'),
                'documents' => self::documentStatus($docs->get($s->id) ?? collect()),
                'bank_change_pending' => isset($pendingBank[$s->id]),
            ];
        })->all()), 'can_manage' => $this->canManage()];
    }

    /**
     * Names only, for the "which supplier?" box when asking to buy.
     *
     * @return list<array{id: string, name: string, email: string|null, phone: string|null}>
     */
    public function search(string $q): array
    {
        if ($this->companiesWhere([Permissions::REQUEST, Permissions::VIEW, Permissions::ORDER, Permissions::SUPPLIERS]) === []) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see suppliers.');
        }
        $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($q))).'%';

        return array_values(Supplier::query()->where('archived', false)->whereRaw('lower(name) like ?', [$term])->orderBy('name')->limit(10)->get()
            ->map(fn (Supplier $s): array => ['id' => $s->id, 'name' => $s->name, 'email' => $s->email, 'phone' => $s->phone])->all());
    }

    public function find(string $id): Supplier
    {
        $s = Supplier::query()->find($id);

        return $s instanceof Supplier ? $s : throw new ProblemException(404, 'not-found', 'Not found', 'That supplier doesn’t exist.');
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $this->assertSee();
        $s = $this->find($id);
        $names = $this->organisations->companyNames();
        $orders = PurchaseOrder::query()->where('supplier_id', $s->id)->where('status', '!=', PurchaseOrder::DRAFT)->orderByDesc('created_at')->limit(50)->get();

        return $this->row($s) + [
            'companies' => array_values(array_map(fn (string $c): array => ['id' => $c, 'name' => $names[$c] ?? 'Another company'], $s->company_ids)),
            'documents' => $this->documents($s),
            'document_status' => self::documentStatus(SupplierDocument::query()->where('supplier_id', $s->id)->get()),
            'orders' => array_values($orders->map(fn (PurchaseOrder $o): array => ['id' => $o->id, 'number' => $o->number, 'company' => $names[$o->company_id] ?? '',
                'status' => $o->status, 'total_minor' => $o->total_minor, 'sent_at' => $o->sent_at?->toIso8601String(), 'supplier_answer' => $o->supplier_answer])->all()),
            // Resolved here: BankDetails needs this service, so it can't be a constructor dependency.
            'bank' => app(BankDetails::class)->for($s),
            'can_manage' => $this->canManage(),
        ];
    }

    /**
     * Adds a supplier. If one with the same VAT number or email exists, says so (unless `force`).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(array $data, bool $force): array
    {
        $this->assertManage();
        if (! $force && ($existing = $this->duplicateOf($data, null)) !== null) {
            throw new ProblemException(409, 'duplicate', 'Already a supplier', "{$existing->name} is already a supplier with the same ".($existing->vat_number !== null && $existing->vat_number === ($data['vat_number'] ?? null) ? 'VAT number' : 'email').'.',
                ['existing' => ['id' => $existing->id, 'name' => $existing->name]]);
        }
        $s = Supplier::query()->create($this->clean($data) + ['company_ids' => $this->allowedCompanies($data['company_ids'] ?? null), 'created_by' => $this->purchasing->userId()]);
        $this->audit->record('purchasing.supplier.created', 'supplier', $s->id, null, ['after' => ['name' => $s->name]]);

        return $this->show($s->id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(string $id, array $data): array
    {
        $this->assertManage();
        $s = $this->find($id);
        $changes = $this->clean($data);
        if (array_key_exists('company_ids', $data)) {
            $changes['company_ids'] = $this->allowedCompanies($data['company_ids']);
        }
        if (array_key_exists('archived', $data)) {
            $changes['archived'] = (bool) $data['archived'];
        }
        $before = $s->only(array_keys($changes));
        $s->fill($changes + ['updated_by' => $this->purchasing->userId()])->save();
        $this->audit->record('purchasing.supplier.updated', 'supplier', $s->id, null, ['before' => $before, 'after' => $changes]);

        return $this->show($s->id);
    }

    /** Uses a supplier in a company (when it's put on an order there). */
    public function usedBy(Supplier $s, string $companyId): void
    {
        if (! in_array($companyId, $s->company_ids, true)) {
            $s->company_ids = [...$s->company_ids, $companyId];
            $s->save();
        }
    }

    /** @return array<string, mixed> */
    public function addDocument(string $id, UploadedFile $file, string $kind, ?string $expiresOn, string $from, ?string $userId): array
    {
        $s = $this->find($id);
        $mime = (string) $file->getMimeType();
        $extension = Photos::TYPES[$mime] ?? throw new ProblemException(422, 'validation', 'Some details need fixing', 'Send a PDF or a photo of the document.',
            ['errors' => ['file' => ['That kind of file can’t be added.']]]);
        $group = $this->tenancy->current()->groupId ?? throw new \LogicException('No workspace.');
        $path = sprintf('%s/suppliers/%s/%s.%s', $group, $s->id, Str::uuid7(), $extension);
        $this->disk()->putFileAs(dirname($path), $file, basename($path));
        $name = (string) preg_replace('/[^\pL\pN ._()-]+/u', '_', basename(str_replace('\\', '/', $file->getClientOriginalName())));
        $doc = SupplierDocument::query()->create(['supplier_id' => $s->id, 'kind' => $kind, 'name' => mb_substr(trim($name, ' .') ?: 'document', 0, 200), 'mime' => $mime,
            'size' => (int) $file->getSize(), 'path' => $path, 'expires_on' => $expiresOn, 'from' => $from, 'uploaded_by' => $userId, 'created_at' => Carbon::now()]);
        $this->audit->record('purchasing.supplier.document', 'supplier', $s->id, null, ['after' => ['kind' => $kind, 'expires_on' => $expiresOn, 'from' => $from]]);

        return $this->presentDocument($doc);
    }

    /**
     * Staff adding a document to a supplier's record.
     *
     * @return array<string, mixed>
     */
    public function staffDocument(string $id, UploadedFile $file, string $kind, ?string $expiresOn): array
    {
        $this->assertManage();

        return $this->addDocument($id, $file, $kind, $expiresOn, 'staff', $this->purchasing->userId());
    }

    /** @return list<array<string, mixed>> */
    public function documents(Supplier $s): array
    {
        return array_values(SupplierDocument::query()->where('supplier_id', $s->id)->orderByDesc('created_at')->get()
            ->map(fn (SupplierDocument $d): array => $this->presentDocument($d))->all());
    }

    /** @return array<string, mixed> */
    public function presentDocument(SupplierDocument $d): array
    {
        return ['id' => $d->id, 'kind' => $d->kind, 'name' => $d->name, 'mime' => $d->mime, 'expires_on' => $d->expires_on?->toDateString(),
            'state' => self::state($d->expires_on), 'from' => $d->from, 'added_at' => $d->created_at->toIso8601String(),
            'url' => URL::temporarySignedRoute('api.v1.purchasing.supplier-documents.file', Carbon::now()->addMinutes(5), ['document' => $d->id])];
    }

    public function documentForDownload(string $groupId, string $id): ?SupplierDocument
    {
        return $this->tenancy->run(new TenantContext($groupId), static fn (): ?SupplierDocument => SupplierDocument::query()->find($id));
    }

    /**
     * A fresh private link to the supplier portal (the old ones keep working until they run out).
     */
    public function portalUrl(Supplier $s, ?string $sentTo, ?string $companyId, ?string $path = null): string
    {
        $token = Str::random(48);
        SupplierLink::query()->create(['supplier_id' => $s->id, 'token_hash' => hash('sha256', $token), 'sent_to' => $sentTo,
            'expires_at' => Carbon::now()->addDays(self::LINK_DAYS), 'created_by' => $this->purchasing->userIdOrNull(), 'created_at' => Carbon::now()]);
        $host = ($companyId !== null ? $this->organisations->companyHost($companyId) : null) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/s/'.$token.($path ?? '');
    }

    /** A link to copy and send to the supplier yourself. */
    public function shareLink(string $id): string
    {
        $this->assertManage();
        $s = $this->find($id);
        $this->audit->record('purchasing.supplier.link', 'supplier', $s->id, null);

        return $this->portalUrl($s, null, null);
    }

    /**
     * B-BBEE and tax clearance: the newest document of each kind and whether it's still valid.
     *
     * @param  iterable<SupplierDocument>  $docs
     * @return array{bbbee: string, tax_clearance: string}
     */
    public static function documentStatus(iterable $docs): array
    {
        $newest = [];
        foreach ($docs as $d) {
            if (! isset($newest[$d->kind]) || $d->created_at->greaterThan($newest[$d->kind]->created_at)) {
                $newest[$d->kind] = $d;
            }
        }

        return ['bbbee' => isset($newest['bbbee']) ? self::state($newest['bbbee']->expires_on) : 'missing',
            'tax_clearance' => isset($newest['tax_clearance']) ? self::state($newest['tax_clearance']->expires_on) : 'missing'];
    }

    public static function state(?Carbon $expires): string
    {
        if ($expires === null) {
            return 'valid';
        }
        $today = Carbon::now('Africa/Johannesburg')->startOfDay();

        return $expires->lessThan($today) ? 'expired' : ($expires->lessThanOrEqualTo($today->copy()->addDays(self::SOON_DAYS)) ? 'expiring' : 'valid');
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.purchasing.disk', 'local'));
    }

    /** @return array<string, mixed> */
    private function row(Supplier $s): array
    {
        return ['id' => $s->id, 'name' => $s->name, 'email' => $s->email, 'phone' => $s->phone, 'contact_name' => $s->contact_name, 'vat_number' => $s->vat_number,
            'registration_number' => $s->registration_number, 'address' => $s->address, 'bbbee_level' => $s->bbbee_level, 'notes' => $s->notes, 'archived' => $s->archived,
            'company_ids' => $s->company_ids];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        $out = [];
        foreach (['name', 'email', 'phone', 'contact_name', 'vat_number', 'registration_number', 'address', 'notes', 'bbbee_level'] as $k) {
            if (array_key_exists($k, $data)) {
                $v = $data[$k];
                $out[$k] = is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
            }
        }
        if (array_key_exists('email', $out) && is_string($out['email'])) {
            $out['email'] = mb_strtolower($out['email']);
        }

        return $out;
    }

    /** @param array<string, mixed> $data */
    public function duplicateOf(array $data, ?string $except): ?Supplier
    {
        $vat = isset($data['vat_number']) && is_string($data['vat_number']) && $data['vat_number'] !== '' ? $data['vat_number'] : null;
        $email = isset($data['email']) && is_string($data['email']) && $data['email'] !== '' ? mb_strtolower(trim($data['email'])) : null;
        if ($vat === null && $email === null) {
            return null;
        }
        $s = Supplier::query()->where('archived', false)->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->where(fn ($q) => $q->when($vat !== null, fn ($w) => $w->orWhere('vat_number', $vat))->when($email !== null, fn ($w) => $w->orWhere('email', $email)))->first();

        return $s instanceof Supplier ? $s : null;
    }

    /** @return list<string> */
    private function allowedCompanies(mixed $ids): array
    {
        $group = $this->organisations->companyIds();
        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_intersect(array_map('strval', $ids), $group));
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function companiesWhere(array $permissions): array
    {
        $out = [];
        foreach ($permissions as $p) {
            foreach ($this->access->companiesWhere($p) as $c) {
                if (! $this->access->isGuestIn($c)) {
                    $out[$c] = true;
                }
            }
        }

        return array_keys($out);
    }

    private function assertSee(): void
    {
        if (! $this->canSee()) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see suppliers.');
        }
    }

    private function assertManage(): void
    {
        if (! $this->canManage()) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t add or change suppliers.');
        }
    }
}
