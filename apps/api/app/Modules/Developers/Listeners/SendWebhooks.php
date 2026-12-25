<?php

declare(strict_types=1);

namespace App\Modules\Developers\Listeners;

use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Events\PaymentReceived;
use App\Modules\Billing\Events\QuoteAccepted;
use App\Modules\Developers\Services\Webhooks;
use App\Modules\Work\Events\JobClosed;
use App\Modules\Work\Events\JobCreated;
use App\Modules\Work\Events\JobStatusChanged;

/**
 * Turns domain events into thin webhook events (Sprint 45B, ADR-0128): ids,
 * numbers and status only. Amounts (with their currency) and names come from
 * the API, so a leaked delivery log holds no money or personal details.
 */
final readonly class SendWebhooks
{
    public function __construct(private Webhooks $webhooks) {}

    public function jobCreated(JobCreated $e): void
    {
        $this->webhooks->dispatch($e->groupId, $e->companyId, 'job.created', ['object' => 'job', 'id' => $e->jobId]);
    }

    public function jobStatusChanged(JobStatusChanged $e): void
    {
        $this->webhooks->dispatch($e->groupId, $e->companyId, 'job.status_changed', ['object' => 'job', 'id' => $e->jobId, 'from' => $e->from, 'to' => $e->to, 'category' => $e->category]);
    }

    public function jobClosed(JobClosed $e): void
    {
        $this->webhooks->dispatch($e->groupId, $e->companyId, 'job.closed', ['object' => 'job', 'id' => $e->jobId, 'category' => $e->category]);
    }

    public function invoiceIssued(InvoiceIssued $e): void
    {
        $this->webhooks->dispatch($e->groupId, $e->companyId, 'invoice.issued', ['object' => 'invoice', 'id' => $e->invoiceId, 'kind' => $e->kind, 'number' => $e->number,
            'issued_on' => $e->issuedOn, 'client_id' => $e->clientId]);
    }

    public function paymentReceived(PaymentReceived $e): void
    {
        $this->webhooks->dispatch($e->groupId, $e->companyId, 'payment.received', ['object' => 'payment', 'id' => $e->paymentId, 'invoice_id' => $e->invoiceId,
            'received_on' => $e->receivedOn, 'paid_in_full' => $e->paidInFull]);
    }

    public function quoteAccepted(QuoteAccepted $e): void
    {
        $this->webhooks->dispatch($e->groupId, $e->companyId, 'quote.accepted', ['object' => 'quote', 'id' => $e->quoteId, 'number' => $e->number, 'client_id' => $e->clientId]);
    }
}
