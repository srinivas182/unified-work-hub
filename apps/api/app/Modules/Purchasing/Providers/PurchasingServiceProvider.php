<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Inbox\Contracts\InboundMailHandler;
use App\Modules\Purchasing\Contracts\InputVat;
use App\Modules\Purchasing\Contracts\JobPurchases;
use App\Modules\Purchasing\Contracts\PurchaseDocuments;
use App\Modules\Purchasing\Contracts\StockPurchasing;
use App\Modules\Purchasing\Contracts\SupplierPayments;
use App\Modules\Purchasing\Events\GoodsReceived;
use App\Modules\Purchasing\Events\PurchaseOrderSent;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Purchasing\Insights\PurchaseInsight;
use App\Modules\Purchasing\Services\InputVatReport;
use App\Modules\Purchasing\Services\InvoiceInbox;
use App\Modules\Purchasing\Services\JobPurchaseTotals;
use App\Modules\Purchasing\Services\Payables;
use App\Modules\Purchasing\Services\PurchaseDocumentsService;
use App\Modules\Purchasing\Services\PurchaseRequests;
use App\Modules\Purchasing\Services\StockPurchasingService;
use App\Modules\Purchasing\Services\SupplierPaymentsService;
use App\Modules\Purchasing\Services\WebhookEvents;
use App\Modules\Purchasing\Summaries\JobPurchaseSummary;
use App\Modules\Purchasing\Summaries\SupplierSummary;
use App\Support\Insights\ModuleInsight;
use App\Support\Summaries\RecordSummary;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class PurchasingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([JobPurchaseSummary::class, SupplierSummary::class], RecordSummary::TAG);
        $this->app->tag([PurchaseInsight::class], ModuleInsight::TAG);
        $this->app->bind(InputVat::class, InputVatReport::class);
        $this->app->bind(PurchaseDocuments::class, PurchaseDocumentsService::class);
        $this->app->bind(JobPurchases::class, JobPurchaseTotals::class);
        $this->app->bind(StockPurchasing::class, StockPurchasingService::class);
        $this->app->bind(SupplierPayments::class, SupplierPaymentsService::class);
        $this->app->tag([InvoiceInbox::class], InboundMailHandler::TAG);
    }

    public function boot(): void
    {
        Event::listen(ApprovalDecided::class, [PurchaseRequests::class, 'decided']);
        Event::listen(ApprovalDecided::class, [Payables::class, 'decided']);
        Event::listen(PurchaseOrderSent::class, [WebhookEvents::class, 'orderSent']);
        Event::listen(GoodsReceived::class, [WebhookEvents::class, 'goodsReceived']);
        Event::listen(SupplierInvoiceConfirmed::class, [WebhookEvents::class, 'invoiceConfirmed']);
    }
}
