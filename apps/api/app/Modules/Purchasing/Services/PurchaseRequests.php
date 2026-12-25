<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Contracts\BusinessDirectory;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Models\PurchaseEvent;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseRequest;
use App\Modules\Purchasing\Models\PurchaseRequestLine;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Notifications\PurchaseNews;
use App\Modules\Purchasing\Permissions;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Asking to buy something (Sprint 23A, ADR-0050). Anyone in the company can
 * ask, with photos; the group's approval rules decide who says yes, and
 * small amounts can be approved straight away. Approved requests wait for
 * someone to order them.
 */
final readonly class PurchaseRequests
{
    public function __construct(
        private PurchasingAccess $access,
        private PurchasingSettings $settings,
        private Numbering $numbering,
        private Photos $photos,
        private ApprovalRequests $approvals,
        private BusinessDirectory $business,
        private Jobs $jobs,
        private People $people,
        private Organisations $organisations,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * `mine`: what I asked for; `all`: everything (needs purchasing.view or ordering); `to_order`: approved, not ordered yet.
     *
     * @return array{requests: list<array<string, mixed>>, to_order_count: int, can_see_all: bool, can_order: bool}
     */
    public function list(string $companyId, string $show): array
    {
        $canAll = $this->access->canAny([Permissions::VIEW, Permissions::ORDER], $companyId);
        $canOrder = $this->access->can(Permissions::ORDER, $companyId);
        if (! $canAll && ! $this->access->can(Permissions::REQUEST, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see this company’s purchase requests.');
        }
        $q = PurchaseRequest::query()->where('company_id', $companyId);
        if ($show === 'mine' || ! $canAll) {
            $q->where('requested_by', $this->access->userId());
        } elseif ($show === 'to_order') {
            $q->where('status', PurchaseRequest::APPROVED);
        }
        $rows = $q->orderByRaw("CASE status WHEN 'approved' THEN 0 WHEN 'awaiting_approval' THEN 1 WHEN 'draft' THEN 2 ELSE 3 END")->orderByDesc('created_at')->limit(200)->get();
        $names = $this->people->names(array_values(array_unique($rows->pluck('requested_by')->all())));
        $photoCounts = DB::table('purchasing_photos')->where('owner_type', 'request')->whereIn('owner_id', $rows->modelKeys())
            ->groupBy('owner_id')->pluck(DB::raw('count(*)'), 'owner_id');
        $orders = PurchaseOrder::query()->whereIn('id', $rows->pluck('order_id')->filter()->all())->pluck('number', 'id');

        return [
            'requests' => array_values($rows->map(fn (PurchaseRequest $r): array => [
                'id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'title' => $r->title, 'total_minor' => $r->total_minor,
                'supplier_name' => $r->supplier_name, 'needed_by' => $r->needed_by?->toDateString(), 'requested_by_name' => $names[$r->requested_by] ?? 'Someone',
                'requested_at' => $r->created_at->toIso8601String(), 'photo_count' => (int) ($photoCounts[$r->id] ?? 0),
                'order_id' => $r->order_id, 'order_number' => $r->order_id !== null ? ($orders[$r->order_id] ?? null) : null,
            ])->all()),
            'to_order_count' => $canOrder ? PurchaseRequest::query()->where(['company_id' => $companyId, 'status' => PurchaseRequest::APPROVED])->count() : 0,
            'can_see_all' => $canAll, 'can_order' => $canOrder,
        ];
    }

    public function find(string $id): PurchaseRequest
    {
        $r = PurchaseRequest::query()->find($id);
        if (! $r instanceof PurchaseRequest || ($r->requested_by !== $this->access->userId() && ! $this->access->canAny([Permissions::VIEW, Permissions::ORDER], $r->company_id))) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That purchase request doesn’t exist, or you can’t see it.');
        }

        return $r;
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        return $this->present($this->find($id));
    }

    /**
     * Starts a request; with `ask` it goes for approval straight away (the phone's one-tap path).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(string $companyId, array $data, bool $ask): array
    {
        $this->access->assert(Permissions::REQUEST, $companyId, 'You can’t ask to buy things for this company.');
        $settings = $this->settings->for($companyId);
        $request = DB::transaction(function () use ($companyId, $data, $settings): PurchaseRequest {
            $r = PurchaseRequest::query()->create(['company_id' => $companyId, 'number' => $this->numbering->next($companyId, 'request', $settings->request_prefix),
                'status' => PurchaseRequest::DRAFT, 'title' => 'New request', 'requested_by' => $this->access->userId(),
                'vat_registered' => $this->business->details($companyId)->vatRegistered, 'prices_include_vat' => true, 'lock_version' => 1]);
            $this->write($r, $data);
            PurchaseEvent::log($companyId, 'request', $r->id, 'created', [], $this->access->userId());
            $this->audit->record('purchasing.request.created', 'purchase_request', $r->id, $companyId, ['after' => ['title' => $r->title, 'total_minor' => $r->total_minor]]);

            return $r;
        });

        return $ask ? $this->submit($request->id) : $this->present($request->refresh());
    }

    /**
     * Changes a draft (or a declined request, which goes back to draft).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function save(string $id, array $data): array
    {
        $r = $this->find($id);
        $this->assertEditable($r);
        if (isset($data['lock_version']) && (int) $data['lock_version'] !== $r->lock_version) {
            throw new ProblemException(409, 'conflict', 'Changed by someone else', 'This request changed since you opened it. Reload to see the latest.');
        }
        DB::transaction(function () use ($r, $data): void {
            $r->status = PurchaseRequest::DRAFT;
            $this->write($r, $data);
            $this->audit->record('purchasing.request.updated', 'purchase_request', $r->id, $r->company_id, ['after' => ['title' => $r->title, 'total_minor' => $r->total_minor]]);
        });

        return $this->present($r->refresh());
    }

    /**
     * Asks for approval, using the group's approval rules. Under the company's
     * automatic limit it's approved straight away.
     *
     * @return array<string, mixed>
     */
    public function submit(string $id): array
    {
        $r = $this->find($id);
        $this->assertEditable($r);
        if (PurchaseRequestLine::query()->where('request_id', $r->id)->doesntExist() && $r->title === 'New request') {
            throw new ProblemException(422, 'not-ready', 'Not ready yet', 'Say what you need before asking.');
        }
        $limit = $this->settings->for($r->company_id)->approve_below_minor;
        if ($limit !== null && $r->total_minor > 0 && $r->total_minor < $limit) {
            $r->forceFill(['status' => PurchaseRequest::APPROVED, 'decided_at' => Carbon::now(), 'lock_version' => $r->lock_version + 1])->save();
            PurchaseEvent::log($r->company_id, 'request', $r->id, 'approved_automatically', ['limit_minor' => $limit], $this->access->userId());
            $this->audit->record('purchasing.request.submitted', 'purchase_request', $r->id, $r->company_id, ['after' => ['total_minor' => $r->total_minor, 'automatic' => true]]);

            return $this->present($r);
        }
        $photos = count($this->photos->for('request', $r->id));
        $details = implode(' · ', array_filter([$r->supplier_name !== null ? 'From '.$r->supplier_name : null, $r->reason,
            $photos > 0 ? $photos.' '.($photos === 1 ? 'photo' : 'photos') : null, $r->needed_by !== null ? 'Needed by '.$r->needed_by->format('j M') : null]));
        $requestId = $this->approvals->askFor($r->company_id, 'purchase', "Buy: {$r->title} ({$r->number})", $r->total_minor > 0 ? $r->total_minor : null,
            $details === '' ? null : mb_substr($details, 0, 1000), $r->job_id, $r->requested_by, 'purchasing', $r->id);
        $r->forceFill(['status' => PurchaseRequest::AWAITING_APPROVAL, 'approval_request_id' => $requestId, 'lock_version' => $r->lock_version + 1])->save();
        PurchaseEvent::log($r->company_id, 'request', $r->id, 'submitted', ['total_minor' => $r->total_minor], $this->access->userId());
        $this->audit->record('purchasing.request.submitted', 'purchase_request', $r->id, $r->company_id, ['after' => ['total_minor' => $r->total_minor]]);

        return $this->present($r);
    }

    /** @return array<string, mixed> */
    public function cancel(string $id): array
    {
        $r = $this->find($id);
        if ($r->requested_by !== $this->access->userId() && ! $this->access->can(Permissions::ORDER, $r->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only the person who asked, or a buyer, can cancel this request.');
        }
        if (in_array($r->status, [PurchaseRequest::ORDERED, PurchaseRequest::CANCELLED], true)) {
            throw new ProblemException(409, 'conflict', 'Can’t cancel', $r->status === PurchaseRequest::ORDERED ? 'This has been ordered. Cancel the order instead.' : 'This request is already cancelled.');
        }
        $r->forceFill(['status' => PurchaseRequest::CANCELLED, 'lock_version' => $r->lock_version + 1])->save();
        PurchaseEvent::log($r->company_id, 'request', $r->id, 'cancelled', [], $this->access->userId());
        $this->audit->record('purchasing.request.cancelled', 'purchase_request', $r->id, $r->company_id);

        return $this->present($r);
    }

    /** The approver's answer (published by Approvals). */
    public function decided(ApprovalDecided $event): void
    {
        if ($event->sourceModule !== 'purchasing' || $event->sourceId === null) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($event->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($event->groupId, $companies), function () use ($event): void {
            $r = PurchaseRequest::query()->find($event->sourceId);
            if (! $r instanceof PurchaseRequest || $r->approval_request_id !== $event->requestId || $r->status !== PurchaseRequest::AWAITING_APPROVAL) {
                return;
            }
            $kind = match ($event->status) {
                'approved' => PurchaseRequest::APPROVED,
                'rejected' => PurchaseRequest::DECLINED,
                default => PurchaseRequest::DRAFT,
            };
            $r->forceFill(['status' => $kind, 'decided_at' => Carbon::now(), 'lock_version' => $r->lock_version + 1])->save();
            PurchaseEvent::log($r->company_id, 'request', $r->id, $kind === PurchaseRequest::DRAFT ? 'approval_cancelled' : $kind, ['status' => $event->status]);
            if ($kind !== PurchaseRequest::DRAFT) {
                $this->tell($r, $kind);
            }
        });
    }

    /** Tells the person who asked (call inside the workspace's context). */
    public function tell(PurchaseRequest $r, string $kind, ?string $orderNumber = null): void
    {
        $this->people->notify([$r->requested_by], (new PurchaseNews($kind, $r->number, $r->title, $orderNumber, $this->webUrl($r->company_id, '/purchases/requests/'.$r->id)))
            ->withBrand($this->organisations->mailBrand($r->company_id)));
    }

    public function webUrl(string $companyId, string $path): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }

    /** @return array<string, mixed> */
    public function present(PurchaseRequest $r): array
    {
        $me = $this->access->userId();
        $names = $this->people->names([$r->requested_by]);
        $job = $r->job_id !== null ? $this->jobs->find($r->job_id) : null;
        $order = $r->order_id !== null ? PurchaseOrder::query()->find($r->order_id) : null;
        $lines = PurchaseRequestLine::query()->where('request_id', $r->id)->orderBy('position')->get();
        $events = PurchaseEvent::query()->where(['subject_type' => 'request', 'subject_id' => $r->id])->orderBy('at')->get();
        $who = $this->people->names(array_values(array_filter(array_unique($events->pluck('user_id')->all()))));
        $mine = $r->requested_by === $me;
        $canOrder = $this->access->can(Permissions::ORDER, $r->company_id);

        return [
            'id' => $r->id, 'company_id' => $r->company_id, 'number' => $r->number, 'status' => $r->status, 'title' => $r->title, 'reason' => $r->reason,
            'needed_by' => $r->needed_by?->toDateString(),
            'supplier' => ['id' => $r->supplier_id, 'name' => $r->supplier_name, 'email' => $r->supplier_email, 'phone' => $r->supplier_phone],
            'job' => $job?->toArray(), 'prices_include_vat' => $r->prices_include_vat, 'vat_registered' => $r->vat_registered,
            'lines' => array_values($lines->map(fn (PurchaseRequestLine $l): array => Lines::present($l))->all()),
            'totals' => ['subtotal_minor' => $r->subtotal_minor, 'vat_minor' => $r->vat_minor, 'total_minor' => $r->total_minor],
            'photos' => $this->photos->for('request', $r->id),
            'requested_by' => ['id' => $r->requested_by, 'name' => $names[$r->requested_by] ?? 'Someone'], 'requested_at' => $r->created_at->toIso8601String(),
            'decided_at' => $r->decided_at?->toIso8601String(),
            'order' => $order instanceof PurchaseOrder ? ['id' => $order->id, 'number' => $order->number, 'status' => $order->status] : null,
            'history' => array_values($events->map(fn (PurchaseEvent $e): array => ['kind' => $e->kind, 'at' => $e->at->toIso8601String(),
                'by' => $e->user_id !== null ? ($who[$e->user_id] ?? null) : null])->all()),
            'can_edit' => $mine && in_array($r->status, [PurchaseRequest::DRAFT, PurchaseRequest::DECLINED], true),
            'can_cancel' => ($mine || $canOrder) && ! in_array($r->status, [PurchaseRequest::ORDERED, PurchaseRequest::CANCELLED], true),
            'can_order' => $canOrder && $r->status === PurchaseRequest::APPROVED,
            'lock_version' => $r->lock_version,
        ];
    }

    private function assertEditable(PurchaseRequest $r): void
    {
        if ($r->requested_by !== $this->access->userId()) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only the person who asked can change this request.');
        }
        if (! in_array($r->status, [PurchaseRequest::DRAFT, PurchaseRequest::DECLINED], true)) {
            throw new ProblemException(409, 'conflict', 'Can’t change now', $r->status === PurchaseRequest::AWAITING_APPROVAL
                ? 'This request is waiting for approval.' : 'This request has already been decided.');
        }
    }

    /** @param array<string, mixed> $data */
    private function write(PurchaseRequest $r, array $data): void
    {
        if (array_key_exists('job_id', $data) && $data['job_id'] !== null) {
            $job = $this->jobs->find((string) $data['job_id']);
            if ($job === null || $job->companyId !== $r->company_id) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'That job isn’t in this company, or you can’t see it.', ['errors' => ['job_id' => ['Pick a job in this company.']]]);
            }
        }
        if (array_key_exists('supplier_id', $data) && $data['supplier_id'] !== null) {
            $supplier = Supplier::query()->where('archived', false)->find((string) $data['supplier_id']);
            if (! $supplier instanceof Supplier) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'That supplier isn’t available.', ['errors' => ['supplier_id' => ['Pick a supplier from the list.']]]);
            }
            $data['supplier_name'] = $supplier->name;
            $data['supplier_email'] = $supplier->email;
            $data['supplier_phone'] = $supplier->phone;
        }
        foreach (['title', 'reason', 'needed_by', 'supplier_id', 'supplier_name', 'supplier_email', 'supplier_phone', 'job_id', 'prices_include_vat'] as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                $r->setAttribute($field, is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value);
            }
        }
        if (trim((string) $r->title) === '') {
            $r->title = 'New request';
        }
        if (isset($data['lines']) && is_array($data['lines'])) {
            /** @var list<array{description: string, quantity_milli: int, unit?: string|null, unit_price_minor: int, vat_code?: string|null}> $input */
            $input = $data['lines'];
            $worked = Lines::work($input, $r->vat_registered, $r->prices_include_vat);
            PurchaseRequestLine::query()->where('request_id', $r->id)->delete();
            foreach ($worked['lines'] as $l) {
                PurchaseRequestLine::query()->create(['company_id' => $r->company_id, 'request_id' => $r->id] + $l);
            }
            $r->fill($worked['totals']);
        } elseif (array_key_exists('prices_include_vat', $data)) {
            $this->rework($r);
        }
        $r->lock_version = ($r->lock_version ?: 0) + 1;
        $r->save();
        if (isset($data['photo_ids']) && is_array($data['photo_ids'])) {
            $this->photos->attach(array_values(array_map('strval', $data['photo_ids'])), $r->company_id, 'request', $r->id);
        }
    }

    private function rework(PurchaseRequest $r): void
    {
        $input = array_values(PurchaseRequestLine::query()->where('request_id', $r->id)->orderBy('position')->get()
            ->map(fn (PurchaseRequestLine $l): array => ['description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit,
                'unit_price_minor' => $l->unit_price_minor, 'vat_code' => $l->vat_code === 'none' ? 'standard' : $l->vat_code, 'stock_item_id' => $l->stock_item_id])->all());
        $worked = Lines::work($input, $r->vat_registered, $r->prices_include_vat);
        PurchaseRequestLine::query()->where('request_id', $r->id)->delete();
        foreach ($worked['lines'] as $l) {
            PurchaseRequestLine::query()->create(['company_id' => $r->company_id, 'request_id' => $r->id] + $l);
        }
        $r->fill($worked['totals']);
    }
}
