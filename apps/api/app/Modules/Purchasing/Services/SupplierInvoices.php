<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Contracts\BusinessDirectory;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Purchasing\Jobs\ReadSupplierInvoice;
use App\Modules\Purchasing\Models\InvoiceMessage;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Permissions;
use App\Support\Http\ProblemException;
use App\Support\Mail\DocumentEmail;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * The supplier invoice inbox (Sprint 23C, ADR-0052): invoices that came by
 * email, the supplier portal or an upload. The AI reads each one; a person
 * with purchasing.invoice.manage checks it, picks the company if it couldn't
 * be routed, and confirms or rejects it. Questions go to the supplier by
 * email, and their replies land back on the same invoice.
 */
final readonly class SupplierInvoices
{
    public function __construct(
        private Access $access,
        private PurchasingAccess $purchasing,
        private Suppliers $suppliers,
        private InvoiceAddresses $addresses,
        private BusinessDirectory $business,
        private CompanyMail $mail,
        private Organisations $organisations,
        private People $people,
        private AuditTrail $audit,
        private FilesystemManager $files,
        private TenantContextManager $tenancy,
        private InvoiceChecks $checks,
        private Webhooks $webhooks,
    ) {}

    /** @return list<string> */
    public function companies(): array
    {
        return array_values(array_filter($this->access->companiesWhere(Permissions::INVOICES), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    /** @return Builder<SupplierInvoice> */
    private function visible(): Builder
    {
        $mine = $this->companies();
        if ($mine === []) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see supplier invoices.');
        }

        return SupplierInvoice::query()->where(fn ($q) => $q->whereIn('company_id', $mine)->orWhereNull('company_id'));
    }

    /** @return array{invoices: list<array<string, mixed>>, counts: array<string, int>, addresses: list<array{company_id: string|null, company: string, address: string}>} */
    public function list(?string $status, ?string $companyId): array
    {
        $q = $this->visible()->when($status !== null, fn ($w) => $w->where('status', $status))->when($companyId !== null, fn ($w) => $w->where('company_id', $companyId));
        $rows = $q->orderByRaw("CASE status WHEN 'to_check' THEN 0 WHEN 'reading' THEN 1 ELSE 2 END")->orderByDesc('created_at')->limit(200)->get();
        $names = $this->organisations->companyNames();
        $counts = $this->visible()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'invoices' => array_values($rows->map(fn (SupplierInvoice $i): array => [
                'id' => $i->id, 'reference' => $i->reference, 'status' => $i->status, 'source' => $i->source, 'company' => $i->company_id !== null ? ($names[$i->company_id] ?? null) : null,
                'company_id' => $i->company_id, 'supplier_name' => $i->supplier_name, 'invoice_number' => $i->invoice_number, 'invoice_date' => $i->invoice_date?->toDateString(),
                'due_date' => $i->due_date?->toDateString(), 'total_minor' => $i->total_minor, 'received_at' => $i->created_at->toIso8601String(),
                'needs_company' => $i->company_id === null, 'has_order' => $i->order_id !== null,
            ])->all()),
            'counts' => array_map('intval', $counts->all()),
            'addresses' => $this->addressList(),
        ];
    }

    /** @return list<array{company_id: string|null, company: string, address: string}> */
    public function addressList(): array
    {
        $names = $this->organisations->companyNames();
        $out = [];
        foreach ($this->companies() as $c) {
            $out[] = ['company' => $names[$c] ?? 'Company'] + $this->addresses->for($c);
        }
        if ($out !== []) {
            $group = $this->organisations->currentGroup();
            array_unshift($out, ['company' => ($group->name ?? 'The group').' (any company)'] + $this->addresses->for(null));
        }

        return $out;
    }

    public function find(string $id): SupplierInvoice
    {
        $i = $this->visible()->find($id);

        return $i instanceof SupplierInvoice ? $i : throw new ProblemException(404, 'not-found', 'Not found', 'That supplier invoice doesn’t exist, or you can’t see it.');
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        return $this->present($this->find($id));
    }

    /**
     * Keeps an invoice file that arrived and reads it in the background. Call inside the workspace's context.
     */
    public function take(?string $companyId, string $source, string $name, string $mime, string $bytes, ?string $fromEmail, ?string $fromName, ?string $subject,
        ?string $messageId, ?string $orderId, ?string $supplierId, ?string $addressCompanyId): SupplierInvoice
    {
        $group = $this->tenancy->current()->groupId ?? throw new \LogicException('No workspace.');
        $extension = Photos::TYPES[$mime] ?? 'bin';
        $path = sprintf('%s/supplier-invoices/%s.%s', $group, Str::uuid7(), $extension);
        $this->disk()->put($path, $bytes);
        $invoice = SupplierInvoice::query()->create([
            'company_id' => $companyId, 'reference' => $this->newReference(), 'status' => SupplierInvoice::READING, 'source' => $source,
            'from_email' => $fromEmail !== null ? mb_strtolower(mb_substr($fromEmail, 0, 254)) : null, 'from_name' => $fromName !== null ? mb_substr($fromName, 0, 160) : null,
            'subject' => $subject !== null ? mb_substr($subject, 0, 300) : null, 'supplier_id' => $supplierId, 'order_id' => $orderId,
            'routed_by' => $companyId !== null ? ($orderId !== null ? 'order' : 'address') : null, 'read' => [],
            'file_path' => $path, 'file_name' => mb_substr((string) preg_replace('/[^\pL\pN ._()-]+/u', '_', $name) ?: 'invoice', 0, 200), 'file_mime' => $mime,
            'file_size' => strlen($bytes), 'file_hash' => hash('sha256', $bytes), 'message_id' => $messageId !== null ? mb_substr($messageId, 0, 300) : null, 'lock_version' => 1,
        ]);
        ReadSupplierInvoice::dispatch($group, $invoice->id, $addressCompanyId);

        return $invoice;
    }

    /**
     * A person adds an invoice they received another way.
     *
     * @return array<string, mixed>
     */
    public function upload(string $companyId, UploadedFile $file): array
    {
        $this->assertIn($companyId);
        $mime = (string) $file->getMimeType();
        if (! isset(Photos::TYPES[$mime])) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add the invoice as a PDF or a photo.', ['errors' => ['file' => ['That kind of file can’t be added.']]]);
        }
        $i = $this->take($companyId, 'upload', $file->getClientOriginalName(), $mime, (string) $file->get(), null, null, null, null, null, null, $companyId);
        $this->audit->record('purchasing.invoice.uploaded', 'supplier_invoice', $i->id, $companyId);

        return $this->present($i->refresh());
    }

    /**
     * Corrects what the AI read, or picks the company, supplier or order.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(string $id, array $data): array
    {
        $i = $this->find($id);
        $this->assertEditable($i);
        if (isset($data['lock_version']) && (int) $data['lock_version'] !== $i->lock_version) {
            throw new ProblemException(409, 'conflict', 'Changed by someone else', 'This invoice changed since you opened it. Reload to see the latest.');
        }
        if (array_key_exists('company_id', $data) && $data['company_id'] !== $i->company_id) {
            if ($data['company_id'] !== null) {
                $this->assertIn((string) $data['company_id']);
            }
            $i->company_id = $data['company_id'] === null ? null : (string) $data['company_id'];
            $i->routed_by = 'person';
            if ($i->order_id !== null && PurchaseOrder::query()->whereKey($i->order_id)->value('company_id') !== $i->company_id) {
                $i->order_id = null;
            }
        }
        if (array_key_exists('order_id', $data)) {
            $order = $data['order_id'] !== null ? PurchaseOrder::query()->find((string) $data['order_id']) : null;
            if ($data['order_id'] !== null && (! $order instanceof PurchaseOrder || ($i->company_id !== null && $order->company_id !== $i->company_id))) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Pick an order of the same company.', ['errors' => ['order_id' => ['Pick an order of the same company.']]]);
            }
            $i->order_id = $order?->id;
            if ($order instanceof PurchaseOrder && $i->company_id === null) {
                $this->assertIn($order->company_id);
                $i->company_id = $order->company_id;
                $i->routed_by = 'person';
            }
            $i->supplier_id ??= $order?->supplier_id;
        }
        if (array_key_exists('supplier_id', $data)) {
            $i->supplier_id = $data['supplier_id'] !== null ? $this->suppliers->find((string) $data['supplier_id'])->id : null;
        }
        foreach (['supplier_name', 'supplier_vat_number', 'invoice_number', 'invoice_date', 'due_date', 'vat_charged', 'subtotal_minor', 'vat_minor', 'total_minor'] as $k) {
            if (array_key_exists($k, $data)) {
                $v = $data[$k];
                $i->setAttribute($k, is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v);
            }
        }
        $i->number_key = InvoiceChecks::numberKey($i->invoice_number);
        $i->lock_version++;
        $i->save();
        $this->audit->record('purchasing.invoice.updated', 'supplier_invoice', $i->id, $i->company_id, ['after' => array_intersect_key($data, array_flip(['company_id', 'order_id', 'invoice_number', 'total_minor']))]);

        return $this->present($i);
    }

    /**
     * Confirms the invoice. Duplicates can't be confirmed; every other warning needs the person's reason, kept on the invoice.
     *
     * @param  array<string, string>  $reasons  check => why it's fine
     * @return array<string, mixed>
     */
    public function confirm(string $id, array $reasons = []): array
    {
        $i = $this->find($id);
        $this->assertEditable($i);
        $company = $i->company_id ?? throw new ProblemException(422, 'needs-company', 'Pick the company', 'Say which company this invoice is for before confirming it.');
        $this->assertIn($company);
        $problems = [];
        if ($i->invoice_number === null) {
            $problems['invoice_number'] = ['Add the invoice number.'];
        }
        if ($i->invoice_date === null) {
            $problems['invoice_date'] = ['Add the invoice date.'];
        }
        if ($i->total_minor <= 0) {
            $problems['total_minor'] = ['Add the total.'];
        }
        if ($i->subtotal_minor + $i->vat_minor !== $i->total_minor) {
            $problems['total_minor'] = ['The amount before VAT plus VAT should equal the total.'];
        }
        if ($problems !== []) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', (string) reset($problems)[0], ['errors' => $problems]);
        }
        // Two presses, or two copies of one invoice confirmed at once: lock the invoice and its
        // supplier, then check again, so it's confirmed (and paid) once. The unique index
        // (Sprint R3) still has the last word.
        $supplierId = null;
        try {
            $i = DB::transaction(function () use ($i, $company, $reasons, &$supplierId): SupplierInvoice {
                $i = SupplierInvoice::query()->whereKey($i->id)->lockForUpdate()->firstOrFail();
                $this->assertEditable($i);
                $supplier = $this->supplierFor($i);
                Supplier::query()->whereKey($supplier->id)->lockForUpdate()->first();
                $supplierId = $supplier->id;
                $i->supplier_id = $supplier->id;
                $i->number_key = InvoiceChecks::numberKey($i->invoice_number);
                $checks = $this->checks->for($i);
                $standing = InvoiceChecks::standing($checks, $reasons);
                if ($standing !== []) {
                    $blocked = array_values(array_filter($standing, fn (array $c): bool => $c['level'] === 'block'));
                    throw new ProblemException(422, $blocked !== [] ? 'duplicate' : 'checks', $blocked !== [] ? 'Already received' : 'Check these first',
                        $blocked !== [] ? $blocked[0]['words'].' Reject this one instead.' : 'Say why each warning is fine before confirming.', ['checks' => $standing]);
                }
                $first = SupplierInvoice::query()->whereKeyNot($i->id)->where(['company_id' => $company, 'supplier_id' => $supplier->id, 'number_key' => $i->number_key, 'status' => SupplierInvoice::CONFIRMED])
                    ->whereNull('duplicate_of')->lockForUpdate()->first();
                if ($first instanceof SupplierInvoice) {
                    throw new ProblemException(422, 'duplicate', 'Already received', InvoiceChecks::alreadyInTheHub($first).' Reject this one instead.');
                }
                $me = $this->purchasing->userId();
                $by = $this->people->names([$me])[$me] ?? 'Someone';
                $overrides = [];
                foreach ($checks as $c) {
                    if ($c['level'] === 'warn') {
                        $overrides[] = ['check' => $c['check'], 'reason' => mb_substr(trim($reasons[$c['check']]), 0, 300), 'by' => $by, 'at' => InvoiceChecks::stamp()];
                    }
                }
                $i->forceFill(['overrides' => $overrides, 'supplier_id' => $supplier->id, 'status' => SupplierInvoice::CONFIRMED, 'confirmed_by' => $me, 'confirmed_at' => Carbon::now(),
                    'lock_version' => $i->lock_version + 1])->save();
                $this->suppliers->usedBy($supplier, $company);
                $this->audit->record('purchasing.invoice.confirmed', 'supplier_invoice', $i->id, $i->company_id, ['after' => ['total_minor' => $i->total_minor, 'vat_minor' => $i->vat_minor, 'overrides' => $overrides]]);
                $event = new SupplierInvoiceConfirmed($i->group_id, $company, $i->id, $i->supplier_id, $i->order_id, (string) $i->invoice_date?->toDateString(),
                    $i->subtotal_minor, $i->vat_minor, $i->total_minor);
                DB::afterCommit(fn () => event($event));

                return $i;
            });
        } catch (QueryException $e) {
            if (! str_contains($e->getMessage(), 'purchasing_invoices_confirmed_once')) {
                throw $e;
            }
            $first = SupplierInvoice::query()->whereKeyNot($i->id)->where(['company_id' => $company, 'supplier_id' => $supplierId, 'number_key' => InvoiceChecks::numberKey($i->invoice_number),
                'status' => SupplierInvoice::CONFIRMED])->first();
            throw new ProblemException(409, 'duplicate', 'Already received', $first instanceof SupplierInvoice ? InvoiceChecks::alreadyInTheHub($first) : 'This invoice is already in the hub.');
        }

        return $this->present($i);
    }

    /** @return array<string, mixed> */
    public function reject(string $id, string $reason): array
    {
        $i = $this->find($id);
        $this->assertEditable($i);
        if ($i->company_id !== null) {
            $this->assertIn($i->company_id);
        }
        $i->forceFill(['status' => SupplierInvoice::REJECTED, 'rejected_reason' => mb_substr(trim($reason), 0, 500), 'lock_version' => $i->lock_version + 1])->save();
        $this->audit->record('purchasing.invoice.rejected', 'supplier_invoice', $i->id, $i->company_id, ['after' => ['reason' => $reason]]);
        $this->write($i, "We can’t accept this invoice: {$reason}", false);
        if ($i->company_id !== null) {
            $this->webhooks->queue($i->company_id, $i->supplier_id, 'invoice.rejected', ['invoice' => self::webhookInvoice($i), 'reason' => $reason]);
        }

        return $this->present($i);
    }

    /** @return array<string, mixed> */
    public function message(string $id, string $body): array
    {
        $i = $this->find($id);
        if ($i->company_id !== null) {
            $this->assertIn($i->company_id);
        }
        $this->write($i, $body, true);
        if ($i->company_id !== null) {
            $this->webhooks->queue($i->company_id, $i->supplier_id, 'invoice.message', ['invoice' => self::webhookInvoice($i), 'body' => mb_substr(trim($body), 0, 4000)]);
        }

        return $this->present($i);
    }

    /** @return array<string, mixed> what a supplier's system is told about its invoice */
    public static function webhookInvoice(SupplierInvoice $i): array
    {
        return ['reference' => $i->reference, 'invoice_number' => $i->invoice_number, 'order_id' => $i->order_id, 'status' => $i->status,
            'total_minor' => $i->total_minor, 'currency' => 'ZAR'];
    }

    /** A message from the supplier (an email reply). Call inside the workspace's context. */
    public function supplierWrote(SupplierInvoice $i, string $name, string $body, ?string $messageId): void
    {
        InvoiceMessage::query()->create(['company_id' => $i->company_id, 'invoice_id' => $i->id, 'from' => 'supplier', 'author_name' => mb_substr($name, 0, 160),
            'body' => mb_substr($body, 0, 8000), 'message_id' => $messageId, 'created_at' => Carbon::now()]);
    }

    /**
     * Finds the invoice an email answers: by the Message-ID it replies to, or the reference in the subject.
     *
     * @param  list<string>  $references
     */
    public function answering(?string $inReplyTo, array $references, string $subject): ?SupplierInvoice
    {
        $ids = [];
        foreach (array_filter([$inReplyTo, ...$references]) as $id) {
            $bare = trim((string) $id, '<> ');
            array_push($ids, $bare, "<{$bare}>");
        }
        if ($ids !== []) {
            $invoiceId = InvoiceMessage::query()->whereIn('message_id', $ids)->where('from', 'staff')->value('invoice_id');
            if ($invoiceId !== null) {
                $i = SupplierInvoice::query()->find($invoiceId);

                return $i instanceof SupplierInvoice ? $i : null;
            }
        }
        if (preg_match('/\[(SI-[A-Z0-9]{6})\]/', $subject, $m) === 1) {
            $i = SupplierInvoice::query()->where('reference', $m[1])->first();

            return $i instanceof SupplierInvoice ? $i : null;
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function present(SupplierInvoice $i): array
    {
        $names = $this->organisations->companyNames();
        $order = $i->order_id !== null ? PurchaseOrder::query()->find($i->order_id) : null;
        $supplier = $i->supplier_id !== null ? Supplier::query()->find($i->supplier_id) : null;
        $editable = in_array($i->status, [SupplierInvoice::TO_CHECK, SupplierInvoice::READING], true);
        $orders = $supplier instanceof Supplier ? PurchaseOrder::query()->where('supplier_id', $supplier->id)->whereNotIn('status', [PurchaseOrder::DRAFT, PurchaseOrder::CANCELLED])
            ->when($i->company_id !== null, fn ($q) => $q->where('company_id', $i->company_id))->orderByDesc('created_at')->limit(20)->get() : collect();

        return [
            'id' => $i->id, 'reference' => $i->reference, 'status' => $i->status, 'source' => $i->source,
            'company_id' => $i->company_id, 'company' => $i->company_id !== null ? ($names[$i->company_id] ?? null) : null, 'routed_by' => $i->routed_by,
            'from' => ['email' => $i->from_email, 'name' => $i->from_name, 'subject' => $i->subject],
            'supplier' => $supplier instanceof Supplier ? ['id' => $supplier->id, 'name' => $supplier->name] : null,
            'supplier_name' => $i->supplier_name, 'supplier_vat_number' => $i->supplier_vat_number, 'invoice_number' => $i->invoice_number,
            'invoice_date' => $i->invoice_date?->toDateString(), 'due_date' => $i->due_date?->toDateString(), 'order_number_seen' => $i->order_number_seen,
            'vat_charged' => $i->vat_charged, 'subtotal_minor' => $i->subtotal_minor, 'vat_minor' => $i->vat_minor, 'total_minor' => $i->total_minor,
            'read_by_ai' => array_keys(array_diff_key($i->read, ['is_invoice' => true, 'bill_to_name' => true, 'bill_to_vat_number' => true])),
            'looks_like_invoice' => ($i->read['is_invoice'] ?? true) !== false,
            'order' => $order instanceof PurchaseOrder ? ['id' => $order->id, 'number' => $order->number, 'total_minor' => $order->total_minor, 'received_minor' => $order->received_minor, 'status' => $order->status] : null,
            'order_choices' => array_values($orders->map(fn (PurchaseOrder $o): array => ['id' => $o->id, 'number' => $o->number, 'total_minor' => $o->total_minor])->all()),
            'file' => ['name' => $i->file_name, 'mime' => $i->file_mime, 'url' => URL::temporarySignedRoute('api.v1.purchasing.supplier-invoices.file', Carbon::now()->addMinutes(10), ['invoice' => $i->id]),
                'shows_inline' => in_array($i->file_mime, Photos::INLINE, true)],
            'messages' => array_values(InvoiceMessage::query()->where('invoice_id', $i->id)->orderBy('created_at')->get()
                ->map(fn (InvoiceMessage $m): array => ['from' => $m->from, 'author' => $m->author_name, 'body' => $m->body, 'at' => $m->created_at->toIso8601String()])->all()),
            'companies' => array_values(array_map(fn (string $c): array => ['id' => $c, 'name' => $names[$c] ?? ''], $this->companies())),
            'confirmed_at' => $i->confirmed_at?->toIso8601String(), 'rejected_reason' => $i->rejected_reason,
            'checks' => $editable ? $this->checks->for($i) : [], 'overrides' => $i->overrides, 'payment_hold' => $this->checks->paymentHold($i),
            'can_edit' => $editable, 'can_write' => $this->replyAddress($i) !== null,
            'received_at' => $i->created_at->toIso8601String(), 'lock_version' => $i->lock_version,
        ];
    }

    public function forDownload(string $groupId, string $id): ?SupplierInvoice
    {
        return $this->tenancy->run(new TenantContext($groupId, $this->organisations->companyIds()), static fn (): ?SupplierInvoice => SupplierInvoice::query()->find($id));
    }

    public function bytes(SupplierInvoice $i): string
    {
        return (string) $this->disk()->get($i->file_path);
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.purchasing.disk', 'local'));
    }

    /** Emails the supplier about the invoice, from the company, with replies coming back to the invoice address. */
    private function write(SupplierInvoice $i, string $body, bool $audit): void
    {
        $to = $this->replyAddress($i);
        if ($to === null) {
            throw new ProblemException(409, 'no-address', 'No email for the supplier', 'There’s no email address for this supplier. Add one on the supplier’s page.');
        }
        $me = $this->purchasing->userId();
        $name = $this->people->names([$me])[$me] ?? 'Someone';
        $domain = (string) config('uwh.inbox.inbound_domain');
        $messageId = 'uwh.'.Str::lower(Str::random(20)).'@'.$domain;
        InvoiceMessage::query()->create(['company_id' => $i->company_id, 'invoice_id' => $i->id, 'from' => 'staff', 'author_name' => $name, 'user_id' => $me,
            'body' => mb_substr(trim($body), 0, 8000), 'message_id' => "<{$messageId}>", 'created_at' => Carbon::now()]);
        $company = $i->company_id !== null ? $this->business->details($i->company_id)->name : ($this->organisations->currentGroup()->name ?? 'Us');
        $about = $i->invoice_number !== null ? "invoice {$i->invoice_number}" : 'your invoice';
        $this->mail->mailer($i->company_id)->to($to)->send(new DocumentEmail('invoice', "About {$about} [{$i->reference}]", $company, $i->reference,
            $i->supplier_name ?? $i->from_name ?? 'there', ["{$name} from {$company} wrote about {$about}:"], trim($body), null, null,
            $i->company_id !== null ? $this->organisations->mailBrand($i->company_id)->toView()['color'] : '#0F766E', null, $this->mail->from($i->company_id),
            $this->addresses->for($i->company_id)['address'], $messageId));
        if ($audit) {
            $this->audit->record('purchasing.invoice.message', 'supplier_invoice', $i->id, $i->company_id);
        }
    }

    private function replyAddress(SupplierInvoice $i): ?string
    {
        if ($i->from_email !== null) {
            return $i->from_email;
        }
        $s = $i->supplier_id !== null ? Supplier::query()->find($i->supplier_id) : null;

        return $s instanceof Supplier ? $s->email : null;
    }

    private function supplierFor(SupplierInvoice $i): Supplier
    {
        $s = $i->supplier_id !== null ? Supplier::query()->find($i->supplier_id) : null;
        if ($s instanceof Supplier) {
            return $s;
        }
        $s = $this->suppliers->duplicateOf(['vat_number' => $i->supplier_vat_number, 'email' => $i->from_email], null);
        if ($s instanceof Supplier) {
            return $s;
        }
        $s = Supplier::query()->create(['name' => $i->supplier_name ?? $i->from_name ?? 'Supplier', 'email' => $i->from_email, 'vat_number' => $i->supplier_vat_number,
            'company_ids' => [], 'created_by' => $this->purchasing->userId()]);
        $this->audit->record('purchasing.supplier.created', 'supplier', $s->id, null, ['after' => ['name' => $s->name, 'from_invoice' => $i->reference]]);

        return $s;
    }

    private function newReference(): string
    {
        do {
            $ref = 'SI-'.strtoupper(substr(str_replace(['0', 'O', '1', 'I'], ['2', '3', '4', '5'], Str::random(10)), 0, 6));
            $ref = (string) preg_replace('/[^A-Z0-9-]/', '7', $ref);
        } while (SupplierInvoice::query()->where('reference', $ref)->exists());

        return $ref;
    }

    private function assertIn(string $companyId): void
    {
        $this->purchasing->assert(Permissions::INVOICES, $companyId, 'You can’t check this company’s supplier invoices.');
    }

    private function assertEditable(SupplierInvoice $i): void
    {
        if (! in_array($i->status, [SupplierInvoice::TO_CHECK, SupplierInvoice::READING], true)) {
            throw new ProblemException(409, 'conflict', 'Already decided', $i->status === SupplierInvoice::CONFIRMED ? 'This invoice has been confirmed.' : 'This invoice was rejected.');
        }
    }
}
