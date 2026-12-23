<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\OrderMessage;
use App\Modules\Purchasing\Models\PurchaseEvent;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\PurchaseRequest;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierDocument;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierLink;
use App\Modules\Purchasing\Notifications\SupplierNews;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * The supplier portal (Sprint 23B, ADR-0051): free for suppliers, no account
 * or password. A private link (sent with each order, kept as a hash, valid
 * for 90 days) shows the supplier their orders from every company in the
 * group. They accept or decline, say when they'll deliver, talk about an
 * order and send their documents. Bank details aren't changed here (Sprint 23D).
 */
final readonly class SupplierPortal
{
    public function __construct(
        private Suppliers $suppliers,
        private OrderPdf $pdf,
        private People $people,
        private Organisations $organisations,
        private PurchaseRequests $requests,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
        private SupplierInvoices $invoices,
        private BankDetails $bank,
    ) {}

    /**
     * @template T
     *
     * @param  \Closure(Supplier, SupplierLink): T  $work
     * @return T
     */
    public function withLink(string $token, \Closure $work): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');

        return $this->tenancy->run(new TenantContext($context->groupId, $this->organisations->companyIds()), function () use ($token, $work): mixed {
            $link = strlen($token) === 48 ? SupplierLink::query()->where('token_hash', hash('sha256', $token))->first() : null;
            $supplier = $link !== null && $link->expires_at->isFuture() ? Supplier::query()->find($link->supplier_id) : null;
            if ($link === null || ! $supplier instanceof Supplier || $supplier->archived) {
                throw new ProblemException(404, 'link-not-found', 'Link not found', 'This link isn’t valid any more. Ask the company to send you a new one.');
            }
            if ($link->last_used_at === null || $link->last_used_at->lt(Carbon::now()->subMinutes(10))) {
                $link->forceFill(['last_used_at' => Carbon::now()])->save();
            }

            return $work($supplier, $link);
        });
    }

    /** @return array<string, mixed> */
    public function home(string $token): array
    {
        return $this->withLink($token, function (Supplier $s): array {
            $names = $this->organisations->companyNames();
            $orders = PurchaseOrder::query()->where('supplier_id', $s->id)->whereNotIn('status', [PurchaseOrder::DRAFT, PurchaseOrder::CANCELLED])
                ->orderByRaw("CASE WHEN supplier_answer IS NULL AND status = 'sent' THEN 0 WHEN status IN ('sent', 'part_received') THEN 1 ELSE 2 END")
                ->orderByDesc('sent_at')->limit(100)->get();

            return [
                'group' => $this->organisations->currentGroup()?->name,
                'supplier' => ['name' => $s->name, 'contact_name' => $s->contact_name, 'email' => $s->email, 'phone' => $s->phone, 'address' => $s->address,
                    'vat_number' => $s->vat_number, 'registration_number' => $s->registration_number, 'bbbee_level' => $s->bbbee_level],
                'orders' => array_values($orders->map(fn (PurchaseOrder $o): array => ['id' => $o->id, 'number' => $o->number, 'company' => $names[$o->company_id] ?? '',
                    'status' => $o->status, 'total_minor' => $o->total_minor, 'sent_at' => $o->sent_at?->toIso8601String(), 'expected_on' => $o->expected_on?->toDateString(),
                    'answer' => $o->supplier_answer, 'needs_answer' => $o->status === PurchaseOrder::SENT && $o->supplier_answer === null])->all()),
                'documents' => array_values(array_map(fn (array $d): array => array_diff_key($d, ['from' => true]), $this->suppliers->documents($s))),
                'document_status' => Suppliers::documentStatus(SupplierDocument::query()->where('supplier_id', $s->id)->get()),
                'bank' => $this->bank->for($s, false),
            ];
        });
    }

    /** @return array<string, mixed> */
    public function order(string $token, string $orderId): array
    {
        return $this->withLink($token, fn (Supplier $s): array => $this->present($this->orderFor($s, $orderId)));
    }

    /** @return array{0: string, 1: string} */
    public function pdf(string $token, string $orderId): array
    {
        return $this->withLink($token, function (Supplier $s) use ($orderId): array {
            $o = $this->orderFor($s, $orderId);

            return ["Purchase order {$o->number}.pdf", $this->pdf->render($o)];
        });
    }

    /** @return array<string, mixed> */
    public function answer(string $token, string $orderId, bool $accept, ?string $promisedOn, ?string $note, string $name): array
    {
        return $this->withLink($token, fn (Supplier $s): array => $this->answerAs($s, null, $orderId, $accept, $promisedOn, $note, $name));
    }

    /**
     * The supplier accepts or declines an order (from the portal, or their own system through the API with `companyId` set).
     *
     * @return array<string, mixed>
     */
    public function answerAs(Supplier $s, ?string $companyId, string $orderId, bool $accept, ?string $promisedOn, ?string $note, string $name): array
    {
        return (function () use ($s, $companyId, $orderId, $accept, $promisedOn, $note, $name): array {
            $o = $this->orderFor($s, $orderId, $companyId);
            if ($o->status !== PurchaseOrder::SENT) {
                throw new ProblemException(409, 'conflict', 'Already on its way', 'Goods have already arrived against this order, or it’s closed.');
            }
            if (! $accept && ($note === null || trim($note) === '')) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Say why you can’t fill the order.', ['errors' => ['note' => ['Say why.']]]);
            }
            $o->forceFill(['supplier_answer' => $accept ? 'accepted' : 'declined', 'supplier_answered_at' => Carbon::now(),
                'supplier_promised_on' => $accept ? $promisedOn : null, 'supplier_note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null])->save();
            PurchaseEvent::log($o->company_id, 'order', $o->id, $accept ? 'supplier_accepted' : 'supplier_declined', ['by' => $name, 'promised_on' => $promisedOn]);
            $this->audit->record($accept ? 'purchasing.order.supplier_accepted' : 'purchasing.order.supplier_declined', 'purchase_order', $o->id, $o->company_id,
                ['after' => ['by' => mb_substr($name, 0, 120), 'promised_on' => $promisedOn]]);
            $detail = $accept ? ($promisedOn !== null ? 'They’ll deliver by '.Carbon::parse($promisedOn)->format('j F').'.' : null) : $o->supplier_note;
            $this->tell($o, $s, $accept ? 'accepted' : 'declined', $detail);

            return $this->present($o);
        })();
    }

    /** @return array<string, mixed> */
    public function message(string $token, string $orderId, string $name, string $body): array
    {
        return $this->withLink($token, fn (Supplier $s): array => $this->messageAs($s, null, $orderId, $name, $body));
    }

    /** @return array<string, mixed> */
    public function messageAs(Supplier $s, ?string $companyId, string $orderId, string $name, string $body): array
    {
        $o = $this->orderFor($s, $orderId, $companyId);
        $text = mb_substr(trim($body), 0, 4000);
        OrderMessage::query()->create(['company_id' => $o->company_id, 'order_id' => $o->id, 'from' => 'supplier', 'author_name' => mb_substr(trim($name) ?: $s->name, 0, 120),
            'body' => $text, 'created_at' => Carbon::now()]);
        $this->tell($o, $s, 'message', mb_substr($text, 0, 300));

        return $this->present($o);
    }

    /**
     * The supplier keeps their own details up to date (not bank details).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function details(string $token, array $data): array
    {
        $this->withLink($token, function (Supplier $s) use ($data): void {
            $changes = [];
            foreach (['contact_name', 'email', 'phone', 'address', 'vat_number', 'registration_number', 'bbbee_level'] as $k) {
                if (array_key_exists($k, $data)) {
                    $v = $data[$k];
                    $changes[$k] = is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
                }
            }
            $before = $s->only(array_keys($changes));
            $s->fill($changes)->save();
            $this->audit->record('purchasing.supplier.updated_by_supplier', 'supplier', $s->id, null, ['before' => $before, 'after' => $changes]);
        });

        return $this->home($token);
    }

    /** @return array<string, mixed> */
    public function document(string $token, UploadedFile $file, string $kind, ?string $expiresOn): array
    {
        return $this->withLink($token, fn (Supplier $s): array => $this->suppliers->addDocument($s->id, $file, $kind, $expiresOn, 'supplier', null));
    }

    /** @return array<string, mixed> the order, with the invoice they sent */
    public function invoice(string $token, string $orderId, UploadedFile $file): array
    {
        return $this->withLink($token, fn (Supplier $s): array => $this->invoiceAs($s, null, $orderId, $file, 'portal'));
    }

    /** @return array<string, mixed> the order, with the invoice they sent */
    public function invoiceAs(Supplier $s, ?string $companyId, string $orderId, UploadedFile $file, string $via): array
    {
        $o = $this->orderFor($s, $orderId, $companyId);
        $mime = (string) $file->getMimeType();
        if (! isset(Photos::TYPES[$mime])) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Send the invoice as a PDF or a photo.', ['errors' => ['file' => ['That kind of file can’t be sent.']]]);
        }
        $i = $this->invoices->take($o->company_id, 'portal', $file->getClientOriginalName(), $mime, (string) $file->get(), $s->email, $s->name, null, null, $o->id, $s->id, $o->company_id);
        $this->audit->record('purchasing.invoice.from_portal', 'supplier_invoice', $i->id, $o->company_id, ['after' => ['order' => $o->number, 'via' => $via]]);

        return $this->present($o);
    }

    /**
     * Orders for a supplier in one company (their own system, through the API).
     *
     * @return list<array<string, mixed>>
     */
    public function ordersAs(Supplier $s, string $companyId, bool $openOnly, ?Carbon $since): array
    {
        return array_values(PurchaseOrder::query()->where('supplier_id', $s->id)->where('company_id', $companyId)
            ->whereNotIn('status', $openOnly ? [PurchaseOrder::DRAFT, PurchaseOrder::CANCELLED, PurchaseOrder::RECEIVED, PurchaseOrder::CLOSED] : [PurchaseOrder::DRAFT])
            ->when($since !== null, fn ($q) => $q->where('updated_at', '>=', $since))->orderByDesc('sent_at')->limit(200)->get()
            ->map(fn (PurchaseOrder $o): array => $this->present($o))->all());
    }

    /** @return array<string, mixed> */
    public function orderAs(Supplier $s, string $companyId, string $orderId): array
    {
        return $this->present($this->orderFor($s, $orderId, $companyId));
    }

    /**
     * The supplier asks to change their bank details, with their bank's confirmation letter. It's checked by phone before it's used.
     *
     * @param  array{bank: string, account_holder: string, account_number: string, branch_code?: string|null, account_type?: string|null}  $data
     * @return array<string, mixed>
     */
    public function bank(string $token, array $data, string $name, UploadedFile $letter): array
    {
        $this->withLink($token, function (Supplier $s) use ($data, $name, $letter): void {
            $doc = $this->suppliers->addDocument($s->id, $letter, 'bank_letter', null, 'supplier', null);
            $this->bank->request($s, $data, 'portal', $name, (string) $doc['id']);
        });

        return $this->home($token);
    }

    private function orderFor(Supplier $s, string $orderId, ?string $companyId = null): PurchaseOrder
    {
        $o = PurchaseOrder::query()->where('supplier_id', $s->id)->whereNotIn('status', [PurchaseOrder::DRAFT, PurchaseOrder::CANCELLED])
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))->find($orderId);

        return $o instanceof PurchaseOrder ? $o : throw new ProblemException(404, 'not-found', 'Not found', 'That order isn’t for you, or it was cancelled.');
    }

    /** @return array<string, mixed> */
    public function present(PurchaseOrder $o): array
    {
        $names = $this->organisations->companyNames();

        return [
            'id' => $o->id, 'number' => $o->number, 'company' => $names[$o->company_id] ?? '', 'status' => $o->status, 'title' => $o->title,
            'deliver_to' => $o->deliver_to, 'expected_on' => $o->expected_on?->toDateString(), 'terms' => $o->terms, 'notes' => $o->notes,
            'prices_include_vat' => $o->prices_include_vat, 'vat_registered' => $o->vat_registered,
            'lines' => array_values(PurchaseOrderLine::query()->where('order_id', $o->id)->orderBy('position')->get()
                ->map(fn (PurchaseOrderLine $l): array => ['description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit,
                    'unit_price_minor' => $l->unit_price_minor, 'total_minor' => $l->total_minor, 'received_milli' => $l->received_milli])->all()),
            'totals' => ['subtotal_minor' => $o->subtotal_minor, 'vat_minor' => $o->vat_minor, 'total_minor' => $o->total_minor],
            'answer' => $o->supplier_answer, 'answered_at' => $o->supplier_answered_at?->toIso8601String(), 'promised_on' => $o->supplier_promised_on?->toDateString(),
            'answer_note' => $o->supplier_note, 'can_answer' => $o->status === PurchaseOrder::SENT,
            'messages' => $this->messages($o),
            'invoices' => array_values(SupplierInvoice::query()->where('order_id', $o->id)->orderBy('created_at')->get()
                ->map(fn (SupplierInvoice $i): array => ['reference' => $i->reference, 'status' => $i->status, 'invoice_number' => $i->invoice_number,
                    'total_minor' => $i->total_minor, 'sent_at' => $i->created_at->toIso8601String(), 'rejected_reason' => $i->rejected_reason])->all()),
        ];
    }

    /** @return list<array{from: string, author: string, body: string, at: string}> */
    public function messages(PurchaseOrder $o): array
    {
        return array_values(OrderMessage::query()->where('order_id', $o->id)->orderBy('created_at')->get()
            ->map(fn (OrderMessage $m): array => ['from' => $m->from, 'author' => $m->author_name, 'body' => $m->body, 'at' => $m->created_at->toIso8601String()])->all());
    }

    private function tell(PurchaseOrder $o, Supplier $s, string $kind, ?string $detail): void
    {
        $who = array_values(array_filter([$o->created_by, $o->request_id !== null ? PurchaseRequest::query()->whereKey($o->request_id)->value('requested_by') : null]));
        if ($who === []) {
            return;
        }
        $this->people->notify(array_values(array_unique(array_map('strval', $who))), (new SupplierNews($kind, $s->name, $o->number, $detail,
            $this->requests->webUrl($o->company_id, '/purchases/orders/'.$o->id)))->withBrand($this->organisations->mailBrand($o->company_id)));
    }
}
