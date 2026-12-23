<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Events\GoodsReceived;
use App\Modules\Purchasing\Events\PurchaseOrderSent;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/** Turns purchasing events into signed updates for connected suppliers (Sprint 24D). */
final readonly class WebhookEvents
{
    public function __construct(private Webhooks $webhooks, private SupplierPortal $portal, private TenantContextManager $tenancy, private Organisations $organisations) {}

    public function orderSent(PurchaseOrderSent $e): void
    {
        $this->in($e->groupId, function () use ($e): void {
            $o = PurchaseOrder::query()->find($e->orderId);
            if ($o instanceof PurchaseOrder) {
                $this->webhooks->queue($o->company_id, $o->supplier_id, 'order.sent', ['order' => $this->portal->present($o)]);
            }
        });
    }

    public function goodsReceived(GoodsReceived $e): void
    {
        $this->in($e->groupId, function () use ($e): void {
            $o = PurchaseOrder::query()->find($e->orderId);
            if ($o instanceof PurchaseOrder) {
                $this->webhooks->queue($o->company_id, $o->supplier_id, 'order.received', ['order' => ['id' => $o->id, 'number' => $o->number, 'status' => $o->status],
                    'received_on' => $e->receivedOn, 'value_minor' => $e->valueMinor, 'complete' => $e->complete]);
            }
        });
    }

    public function invoiceConfirmed(SupplierInvoiceConfirmed $e): void
    {
        $this->in($e->groupId, function () use ($e): void {
            $i = SupplierInvoice::query()->find($e->invoiceId);
            if ($i instanceof SupplierInvoice && $i->company_id !== null) {
                $this->webhooks->queue($i->company_id, $i->supplier_id, 'invoice.confirmed', ['invoice' => SupplierInvoices::webhookInvoice($i)]);
            }
        });
    }

    /** @param \Closure(): void $fn */
    private function in(string $groupId, \Closure $fn): void
    {
        $companies = $this->tenancy->run(new TenantContext($groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($groupId, $companies), $fn);
    }
}
