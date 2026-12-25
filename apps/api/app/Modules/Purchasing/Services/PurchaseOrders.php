<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Contracts\BusinessDirectory;
use App\Modules\Identity\Contracts\People;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Events\PurchaseOrderSent;
use App\Modules\Purchasing\Models\OrderMessage;
use App\Modules\Purchasing\Models\PurchaseEvent;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\PurchaseRequest;
use App\Modules\Purchasing\Models\PurchaseRequestLine;
use App\Modules\Purchasing\Models\Receipt;
use App\Modules\Purchasing\Models\ReceiptLine;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Permissions;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Mail\DocumentEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Purchase orders (Sprint 23A, ADR-0050): made from an approved request in
 * one tap (or from scratch by a buyer), sent to the supplier with the PDF,
 * then received in one or more deliveries.
 */
final readonly class PurchaseOrders
{
    public const OPEN = [PurchaseOrder::SENT, PurchaseOrder::PART_RECEIVED];

    public function __construct(
        private PurchasingAccess $access,
        private PurchasingSettings $settings,
        private PurchaseRequests $requests,
        private Numbering $numbering,
        private Photos $photos,
        private OrderPdf $pdf,
        private BusinessDirectory $business,
        private CompanyMail $mail,
        private Organisations $organisations,
        private Jobs $jobs,
        private People $people,
        private AuditTrail $audit,
        private Suppliers $suppliers,
        private SupplierPortal $portal,
        private Webhooks $webhooks,
    ) {}

    /**
     * Buyers and people who can see purchases see every order; people who only receive see open ones.
     *
     * @return array{orders: list<array<string, mixed>>, can_order: bool}
     */
    public function list(string $companyId, ?string $status): array
    {
        $all = $this->access->canAny([Permissions::VIEW, Permissions::ORDER], $companyId);
        if (! $all && ! $this->access->can(Permissions::RECEIVE, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see this company’s purchase orders.');
        }
        $q = PurchaseOrder::query()->where('company_id', $companyId);
        if (! $all || $status === 'open') {
            $q->whereIn('status', self::OPEN);
        } elseif ($status !== null) {
            $q->where('status', $status);
        }
        $rows = $q->orderByRaw("CASE status WHEN 'draft' THEN 0 WHEN 'sent' THEN 1 WHEN 'part_received' THEN 2 ELSE 3 END")->orderByDesc('created_at')->limit(200)->get();
        $today = Carbon::now('Africa/Johannesburg')->toDateString();

        return ['orders' => array_values($rows->map(fn (PurchaseOrder $o): array => [
            'id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'title' => $o->title, 'supplier_name' => $o->supplier['name'] ?? null,
            'total_minor' => $o->total_minor, 'received_minor' => $o->received_minor, 'expected_on' => $o->expected_on?->toDateString(),
            'late' => in_array($o->status, self::OPEN, true) && $o->expected_on !== null && $o->expected_on->toDateString() < $today,
            'sent_at' => $o->sent_at?->toIso8601String(), 'job_id' => $o->job_id,
        ])->all()), 'can_order' => $this->access->can(Permissions::ORDER, $companyId)];
    }

    public function find(string $id): PurchaseOrder
    {
        $o = PurchaseOrder::query()->find($id);
        if (! $o instanceof PurchaseOrder) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That purchase order doesn’t exist, or you can’t see it.');
        }
        $all = $this->access->canAny([Permissions::VIEW, Permissions::ORDER], $o->company_id);
        $receiver = $this->access->can(Permissions::RECEIVE, $o->company_id) && $o->status !== PurchaseOrder::DRAFT;
        $asker = $o->request_id !== null && PurchaseRequest::query()->whereKey($o->request_id)->where('requested_by', $this->access->userId())->exists();
        if (! $all && ! $receiver && ! $asker) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That purchase order doesn’t exist, or you can’t see it.');
        }

        return $o;
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        return $this->present($this->find($id));
    }

    /**
     * Turns an approved request into a draft order with its lines and supplier.
     *
     * @return array<string, mixed>
     */
    public function fromRequest(string $requestId): array
    {
        $r = $this->requests->find($requestId);
        $this->access->assert(Permissions::ORDER, $r->company_id, 'You can’t order for this company.');
        $settings = $this->settings->for($r->company_id);
        $order = DB::transaction(function () use ($r, $settings): PurchaseOrder {
            $locked = PurchaseRequest::query()->whereKey($r->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PurchaseRequest::APPROVED) {
                throw new ProblemException(409, 'conflict', 'Not ready to order', $locked->status === PurchaseRequest::ORDERED ? 'This request has already been ordered.' : 'Only approved requests can be ordered.');
            }
            $o = PurchaseOrder::query()->create([
                'company_id' => $r->company_id, 'number' => $this->numbering->next($r->company_id, 'order', $settings->order_prefix), 'status' => PurchaseOrder::DRAFT,
                'request_id' => $r->id, 'supplier_id' => $r->supplier_id, 'supplier' => $r->supplier_id !== null ? $this->snapshot($this->suppliers->find($r->supplier_id))
                    : array_filter(['name' => $r->supplier_name, 'email' => $r->supplier_email, 'phone' => $r->supplier_phone], fn ($v) => $v !== null),
                'job_id' => $r->job_id, 'title' => $r->title, 'deliver_to' => $settings->deliver_to, 'expected_on' => $r->needed_by, 'terms' => $settings->order_terms,
                'prices_include_vat' => $r->prices_include_vat, 'vat_registered' => $r->vat_registered, 'subtotal_minor' => $r->subtotal_minor, 'vat_minor' => $r->vat_minor,
                'total_minor' => $r->total_minor, 'created_by' => $this->access->userId(), 'lock_version' => 1,
            ]);
            foreach (PurchaseRequestLine::query()->where('request_id', $r->id)->orderBy('position')->get() as $l) {
                PurchaseOrderLine::query()->create(['company_id' => $o->company_id, 'order_id' => $o->id, 'position' => $l->position, 'description' => $l->description,
                    'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit, 'unit_price_minor' => $l->unit_price_minor, 'vat_code' => $l->vat_code,
                    'vat_rate_bp' => $l->vat_rate_bp, 'net_minor' => $l->net_minor, 'vat_minor' => $l->vat_minor, 'total_minor' => $l->total_minor, 'received_milli' => 0,
                    'stock_item_id' => $l->stock_item_id]);
            }
            $locked->forceFill(['status' => PurchaseRequest::ORDERED, 'order_id' => $o->id, 'lock_version' => $locked->lock_version + 1])->save();
            PurchaseEvent::log($r->company_id, 'request', $r->id, 'ordered', ['order' => $o->number], $this->access->userId());
            PurchaseEvent::log($r->company_id, 'order', $o->id, 'created', ['request' => $r->number], $this->access->userId());
            $this->audit->record('purchasing.order.created', 'purchase_order', $o->id, $o->company_id, ['after' => ['request' => $r->number, 'total_minor' => $o->total_minor]]);

            return $o;
        });

        return $this->present($order);
    }

    /**
     * A blank draft order (a buyer ordering without a request).
     *
     * @return array<string, mixed>
     */
    public function create(string $companyId): array
    {
        $this->access->assert(Permissions::ORDER, $companyId, 'You can’t order for this company.');
        $settings = $this->settings->for($companyId);
        $order = DB::transaction(function () use ($companyId, $settings): PurchaseOrder {
            $o = PurchaseOrder::query()->create(['company_id' => $companyId, 'number' => $this->numbering->next($companyId, 'order', $settings->order_prefix),
                'status' => PurchaseOrder::DRAFT, 'supplier' => [], 'deliver_to' => $settings->deliver_to, 'terms' => $settings->order_terms,
                'vat_registered' => $this->business->details($companyId)->vatRegistered, 'prices_include_vat' => false, 'created_by' => $this->access->userId(), 'lock_version' => 1]);
            PurchaseEvent::log($companyId, 'order', $o->id, 'created', [], $this->access->userId());
            $this->audit->record('purchasing.order.created', 'purchase_order', $o->id, $companyId);

            return $o;
        });

        return $this->present($order);
    }

    /**
     * Changes a draft order: supplier, delivery, terms and lines.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function save(string $id, array $data): array
    {
        $o = $this->find($id);
        $this->access->assert(Permissions::ORDER, $o->company_id, 'You can’t change this company’s orders.');
        if ($o->status !== PurchaseOrder::DRAFT) {
            throw new ProblemException(409, 'conflict', 'Already sent', 'This order has gone to the supplier, so it can’t change. Cancel it and make a new one if needed.');
        }
        if (isset($data['lock_version']) && (int) $data['lock_version'] !== $o->lock_version) {
            throw new ProblemException(409, 'conflict', 'Changed by someone else', 'This order changed since you opened it. Reload to see the latest.');
        }
        if (array_key_exists('job_id', $data) && $data['job_id'] !== null) {
            $job = $this->jobs->find((string) $data['job_id']);
            if ($job === null || $job->companyId !== $o->company_id) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'That job isn’t in this company, or you can’t see it.', ['errors' => ['job_id' => ['Pick a job in this company.']]]);
            }
        }
        DB::transaction(function () use ($o, $data): void {
            if (array_key_exists('supplier_id', $data)) {
                $o->supplier_id = $data['supplier_id'] === null ? null : (string) $data['supplier_id'];
                if ($o->supplier_id !== null) {
                    $supplier = $this->suppliers->find($o->supplier_id);
                    $o->supplier = $this->snapshot($supplier);
                    $this->suppliers->usedBy($supplier, $o->company_id);
                }
            }
            if (isset($data['supplier']) && is_array($data['supplier']) && ! isset($data['supplier_id'])) {
                $o->supplier = array_filter(array_map(fn ($v) => is_string($v) && trim($v) !== '' ? trim($v) : null,
                    array_intersect_key($data['supplier'], array_flip(['name', 'email', 'phone', 'address', 'vat_number']))), fn ($v) => $v !== null);
            }
            foreach (['title', 'deliver_to', 'expected_on', 'notes', 'terms', 'job_id', 'prices_include_vat'] as $field) {
                if (array_key_exists($field, $data)) {
                    $v = $data[$field];
                    $o->setAttribute($field, is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v);
                }
            }
            $lines = isset($data['lines']) && is_array($data['lines']) ? $data['lines'] : (array_key_exists('prices_include_vat', $data) ? $this->linesOf($o) : null);
            if ($lines !== null) {
                /** @var list<array{description: string, quantity_milli: int, unit?: string|null, unit_price_minor: int, vat_code?: string|null}> $lines */
                $worked = Lines::work($lines, $o->vat_registered, $o->prices_include_vat);
                PurchaseOrderLine::query()->where('order_id', $o->id)->delete();
                foreach ($worked['lines'] as $l) {
                    PurchaseOrderLine::query()->create(['company_id' => $o->company_id, 'order_id' => $o->id, 'received_milli' => 0] + $l);
                }
                $o->fill($worked['totals']);
            }
            $o->forceFill(['updated_by' => $this->access->userId(), 'lock_version' => $o->lock_version + 1])->save();
            $this->audit->record('purchasing.order.updated', 'purchase_order', $o->id, $o->company_id, ['after' => ['total_minor' => $o->total_minor]]);
        });

        return $this->present($o->refresh());
    }

    /**
     * Sends the order: by email with the PDF, or marked as sent after the buyer
     * shared the PDF themselves. Sending again is fine while nothing has arrived.
     *
     * @return array<string, mixed>
     */
    public function send(string $id, string $channel, ?string $to, ?string $message): array
    {
        $o = $this->find($id);
        $this->access->assert(Permissions::ORDER, $o->company_id, 'You can’t send this company’s orders.');
        if (! in_array($o->status, [PurchaseOrder::DRAFT, PurchaseOrder::SENT], true)) {
            throw new ProblemException(409, 'conflict', 'Can’t send now', 'Goods have already arrived against this order, or it’s closed.');
        }
        if (trim((string) ($o->supplier['name'] ?? '')) === '' || PurchaseOrderLine::query()->where('order_id', $o->id)->doesntExist()) {
            throw new ProblemException(422, 'not-ready', 'Not ready yet', 'Add the supplier and at least one line before sending.');
        }
        $supplier = $this->linkSupplier($o, $channel === 'email' ? $to : null);
        if ($channel === 'email') {
            $url = $this->suppliers->portalUrl($supplier, $to, $o->company_id, '/orders/'.$o->id);
            $details = $this->business->details($o->company_id);
            $brand = $this->organisations->mailBrand($o->company_id);
            $this->mail->mailer($o->company_id)->to((string) $to)->send(new DocumentEmail(
                'purchase order', "Purchase order {$o->number} from {$details->name}", $details->name, $o->number, (string) ($o->supplier['name'] ?? 'there'),
                array_values(array_filter(["Please find our purchase order {$o->number} for ".Lines::money($o->total_minor).' attached.',
                    $o->expected_on !== null ? 'We need it by '.$o->expected_on->format('j F Y').'.' : null,
                    'Accept it and tell us when you’ll deliver with the button below. You can ask us questions there too.',
                    "Please put {$o->number} on your delivery note and invoice."])),
                $message, 'Open the order', $url, $brand->toView()['color'], $this->pdf->render($o), $this->mail->from($o->company_id),
            ));
        }
        $first = $o->status === PurchaseOrder::DRAFT;
        $o->forceFill(['status' => PurchaseOrder::SENT, 'sent_at' => $o->sent_at ?? Carbon::now(), 'sent_via' => $channel, 'lock_version' => $o->lock_version + 1])->save();
        PurchaseEvent::log($o->company_id, 'order', $o->id, $first ? 'sent' : 'resent', ['channel' => $channel, 'to' => $to], $this->access->userId());
        $this->audit->record($first ? 'purchasing.order.sent' : 'purchasing.order.resent', 'purchase_order', $o->id, $o->company_id, ['after' => ['channel' => $channel]]);
        if ($first) {
            event(new PurchaseOrderSent($o->group_id, $o->company_id, $o->id, $o->number, $o->job_id, $o->total_minor));
            $request = $o->request_id !== null ? PurchaseRequest::query()->find($o->request_id) : null;
            if ($request instanceof PurchaseRequest) {
                $this->requests->tell($request, 'ordered', $o->number);
            }
        }

        return $this->present($o);
    }

    /** @return array{0: string, 1: string} file name and PDF bytes */
    public function pdfFor(string $id): array
    {
        $o = $this->find($id);

        return ["Purchase order {$o->number}.pdf", $this->pdf->render($o)];
    }

    /**
     * Cancels an order nothing has arrived against. Its request goes back to approved, ready to order again.
     *
     * @return array<string, mixed>
     */
    public function cancel(string $id, ?string $reason): array
    {
        $o = $this->find($id);
        $this->access->assert(Permissions::ORDER, $o->company_id, 'You can’t cancel this company’s orders.');
        if (! in_array($o->status, [PurchaseOrder::DRAFT, PurchaseOrder::SENT], true)) {
            throw new ProblemException(409, 'conflict', 'Can’t cancel', 'Goods have already arrived against this order. Close it instead.');
        }
        DB::transaction(function () use ($o, $reason): void {
            $o->forceFill(['status' => PurchaseOrder::CANCELLED, 'closed_reason' => $reason, 'lock_version' => $o->lock_version + 1])->save();
            if ($o->request_id !== null) {
                PurchaseRequest::query()->whereKey($o->request_id)->where('order_id', $o->id)->update(['status' => PurchaseRequest::APPROVED, 'order_id' => null]);
            }
            PurchaseEvent::log($o->company_id, 'order', $o->id, 'cancelled', ['reason' => $reason], $this->access->userId());
            $this->audit->record('purchasing.order.cancelled', 'purchase_order', $o->id, $o->company_id, ['after' => ['reason' => $reason]]);
            $this->webhooks->queue($o->company_id, $o->supplier_id, 'order.cancelled', ['order' => ['id' => $o->id, 'number' => $o->number], 'reason' => $reason]);
        });

        return $this->present($o);
    }

    /**
     * Closes an order that arrived in part: the rest isn't coming.
     *
     * @return array<string, mixed>
     */
    public function close(string $id, string $reason): array
    {
        $o = $this->find($id);
        $this->access->assert(Permissions::ORDER, $o->company_id, 'You can’t close this company’s orders.');
        if ($o->status !== PurchaseOrder::PART_RECEIVED) {
            throw new ProblemException(409, 'conflict', 'Can’t close', 'Only an order that arrived in part can be closed.');
        }
        $o->forceFill(['status' => PurchaseOrder::CLOSED, 'closed_reason' => $reason, 'lock_version' => $o->lock_version + 1])->save();
        PurchaseEvent::log($o->company_id, 'order', $o->id, 'closed', ['reason' => $reason], $this->access->userId());
        $this->audit->record('purchasing.order.closed', 'purchase_order', $o->id, $o->company_id, ['after' => ['reason' => $reason]]);

        return $this->present($o);
    }

    /** @return array<string, mixed> */
    public function present(PurchaseOrder $o): array
    {
        $lines = PurchaseOrderLine::query()->where('order_id', $o->id)->orderBy('position')->get();
        $receipts = Receipt::query()->where('order_id', $o->id)->orderBy('created_at')->get();
        $receiptLines = ReceiptLine::query()->whereIn('receipt_id', $receipts->modelKeys())->get()->groupBy('receipt_id');
        $events = PurchaseEvent::query()->where(['subject_type' => 'order', 'subject_id' => $o->id])->orderBy('at')->get();
        $names = $this->people->names(array_values(array_filter(array_unique(array_merge($events->pluck('user_id')->all(), $receipts->pluck('received_by')->all())))));
        $request = $o->request_id !== null ? PurchaseRequest::query()->find($o->request_id) : null;
        $job = $o->job_id !== null ? $this->jobs->find($o->job_id) : null;
        $descriptions = $lines->pluck('description', 'id');
        $canOrder = $this->access->can(Permissions::ORDER, $o->company_id);
        $today = Carbon::now('Africa/Johannesburg')->toDateString();

        return [
            'id' => $o->id, 'company_id' => $o->company_id, 'number' => $o->number, 'status' => $o->status, 'title' => $o->title, 'supplier' => (object) $o->supplier,
            'job' => $job?->toArray(), 'deliver_to' => $o->deliver_to, 'expected_on' => $o->expected_on?->toDateString(),
            'late' => in_array($o->status, self::OPEN, true) && $o->expected_on !== null && $o->expected_on->toDateString() < $today,
            'notes' => $o->notes, 'terms' => $o->terms, 'prices_include_vat' => $o->prices_include_vat, 'vat_registered' => $o->vat_registered,
            'lines' => array_values($lines->map(fn (PurchaseOrderLine $l): array => Lines::present($l) + ['received_milli' => $l->received_milli])->all()),
            'totals' => ['subtotal_minor' => $o->subtotal_minor, 'vat_minor' => $o->vat_minor, 'total_minor' => $o->total_minor], 'received_minor' => $o->received_minor,
            'request' => $request instanceof PurchaseRequest ? ['id' => $request->id, 'number' => $request->number, 'requested_by' => $this->people->names([$request->requested_by])[$request->requested_by] ?? null] : null,
            'receipts' => array_values($receipts->map(fn (Receipt $rc): array => [
                'id' => $rc->id, 'number' => $rc->number, 'received_on' => $rc->received_on->toDateString(), 'note' => $rc->note, 'value_minor' => $rc->value_minor,
                'received_by' => $names[$rc->received_by] ?? 'Someone', 'photos' => $this->photos->for('receipt', $rc->id),
                'lines' => array_values(($receiptLines[$rc->id] ?? collect())->map(fn (ReceiptLine $rl): array => ['description' => (string) ($descriptions[$rl->order_line_id] ?? ''),
                    'quantity_milli' => $rl->quantity_milli, 'problem' => $rl->problem])->all()),
            ])->all()),
            'sent_at' => $o->sent_at?->toIso8601String(), 'sent_via' => $o->sent_via, 'closed_reason' => $o->closed_reason,
            'supplier_id' => $o->supplier_id,
            'supplier_answer' => $o->supplier_answer === null ? null : ['answer' => $o->supplier_answer, 'at' => $o->supplier_answered_at?->toIso8601String(),
                'promised_on' => $o->supplier_promised_on?->toDateString(), 'note' => $o->supplier_note],
            'messages' => $this->portal->messages($o),
            'can_message' => $canOrder && $o->status !== PurchaseOrder::DRAFT && $o->supplier_id !== null,
            'history' => array_values($events->map(fn (PurchaseEvent $e): array => ['kind' => $e->kind, 'at' => $e->at->toIso8601String(),
                'by' => $e->user_id !== null ? ($names[$e->user_id] ?? null) : null])->all()),
            'can_edit' => $canOrder && $o->status === PurchaseOrder::DRAFT,
            'can_send' => $canOrder && in_array($o->status, [PurchaseOrder::DRAFT, PurchaseOrder::SENT], true),
            'can_receive' => $this->access->can(Permissions::RECEIVE, $o->company_id) && in_array($o->status, self::OPEN, true),
            'can_cancel' => $canOrder && in_array($o->status, [PurchaseOrder::DRAFT, PurchaseOrder::SENT], true),
            'can_close' => $canOrder && $o->status === PurchaseOrder::PART_RECEIVED,
            'lock_version' => $o->lock_version,
        ];
    }

    /**
     * Writes to the supplier about the order; they get an email with a link to reply in the portal.
     *
     * @return array<string, mixed>
     */
    public function message(string $id, string $body): array
    {
        $o = $this->find($id);
        $this->access->assert(Permissions::ORDER, $o->company_id, 'You can’t write to this company’s suppliers.');
        $supplier = $o->supplier_id !== null ? Supplier::query()->find($o->supplier_id) : null;
        if ($o->status === PurchaseOrder::DRAFT || ! $supplier instanceof Supplier) {
            throw new ProblemException(409, 'conflict', 'Send the order first', 'Send the order to the supplier first, then you can write to them about it.');
        }
        $me = $this->access->userId();
        $name = $this->people->names([$me])[$me] ?? 'Someone';
        $text = mb_substr(trim($body), 0, 4000);
        OrderMessage::query()->create(['company_id' => $o->company_id, 'order_id' => $o->id, 'from' => 'staff', 'author_name' => $name, 'user_id' => $me, 'body' => $text, 'created_at' => Carbon::now()]);
        $this->audit->record('purchasing.order.message', 'purchase_order', $o->id, $o->company_id);
        $this->webhooks->queue($o->company_id, $o->supplier_id, 'order.message', ['order' => ['id' => $o->id, 'number' => $o->number], 'from' => $name, 'body' => $text]);
        if ($supplier->email !== null) {
            $details = $this->business->details($o->company_id);
            $this->mail->mailer($o->company_id)->to($supplier->email)->send(new DocumentEmail('purchase order', "About order {$o->number} from {$details->name}", $details->name, $o->number,
                $supplier->contact_name ?? $supplier->name, ["{$name} wrote about order {$o->number}:"], $text, 'Reply', $this->suppliers->portalUrl($supplier, $supplier->email, $o->company_id, '/orders/'.$o->id),
                $this->organisations->mailBrand($o->company_id)->toView()['color'], null, $this->mail->from($o->company_id)));
        }

        return $this->present($o);
    }

    /** Puts the order's supplier on the group's supplier list if it isn't there yet (matched by email, then name). */
    private function linkSupplier(PurchaseOrder $o, ?string $email): Supplier
    {
        $existing = $o->supplier_id !== null ? Supplier::query()->find($o->supplier_id) : null;
        if (! $existing instanceof Supplier) {
            $snapshot = $o->supplier;
            $mail = $email ?? ($snapshot['email'] ?? null);
            $existing = $this->suppliers->duplicateOf(['email' => $mail, 'vat_number' => $snapshot['vat_number'] ?? null], null)
                ?? Supplier::query()->where('archived', false)->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) ($snapshot['name'] ?? '')))])->first();
            if (! $existing instanceof Supplier) {
                $existing = Supplier::query()->create(['name' => (string) ($snapshot['name'] ?? 'Supplier'), 'email' => $mail !== null ? mb_strtolower($mail) : null,
                    'phone' => $snapshot['phone'] ?? null, 'address' => $snapshot['address'] ?? null, 'vat_number' => $snapshot['vat_number'] ?? null,
                    'company_ids' => [], 'created_by' => $this->access->userId()]);
                $this->audit->record('purchasing.supplier.created', 'supplier', $existing->id, null, ['after' => ['name' => $existing->name, 'from_order' => $o->number]]);
            }
            $o->supplier_id = $existing->id;
            $o->save();
        }
        if ($email !== null && $existing->email === null) {
            $existing->email = mb_strtolower($email);
            $existing->save();
        }
        $this->suppliers->usedBy($existing, $o->company_id);

        return $existing;
    }

    /** @return array{name: string, email?: string, phone?: string, address?: string, vat_number?: string} */
    private function snapshot(Supplier $s): array
    {
        return ['name' => $s->name] + array_filter(['email' => $s->email, 'phone' => $s->phone, 'address' => $s->address, 'vat_number' => $s->vat_number], fn ($v) => $v !== null);
    }

    /** @return list<array{description: string, quantity_milli: int, unit: string|null, unit_price_minor: int, vat_code: string}> */
    private function linesOf(PurchaseOrder $o): array
    {
        return array_values(PurchaseOrderLine::query()->where('order_id', $o->id)->orderBy('position')->get()
            ->map(fn (PurchaseOrderLine $l): array => ['description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit,
                'unit_price_minor' => $l->unit_price_minor, 'vat_code' => $l->vat_code === 'none' ? 'standard' : $l->vat_code, 'stock_item_id' => $l->stock_item_id])->all());
    }
}
