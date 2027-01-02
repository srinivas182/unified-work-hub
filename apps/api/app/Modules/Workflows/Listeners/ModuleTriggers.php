<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Listeners;

use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Events\InvoiceOverdue;
use App\Modules\Billing\Events\PaymentReceived;
use App\Modules\Billing\Events\QuoteAccepted;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Clients\Events\ClientAdded;
use App\Modules\Expenses\Events\ExpenseApproved;
use App\Modules\Expenses\Events\ExpenseSubmitted;
use App\Modules\Identity\Contracts\People;
use App\Modules\Leave\Events\LeaveRequested;
use App\Modules\Payroll\Events\PayRunFinalised;
use App\Modules\Purchasing\Contracts\PurchaseDocuments;
use App\Modules\Purchasing\Events\GoodsReceived;
use App\Modules\Purchasing\Events\SupplierInvoiceConfirmed;
use App\Modules\Sales\Events\DealWon;
use App\Modules\Site\Events\VariationApproved;
use App\Modules\Targets\Events\TimeTargetMissed;
use App\Modules\Time\Events\TimesheetApproved;
use App\Modules\Workflows\Engine\Triggers;
use App\Modules\Workflows\Services\Runner;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Starts workflows from other modules' events (R4, ADR-0170). Runs in the
 * background after the change is saved, so a workflow can never hold up or
 * undo the thing that happened (issuing an invoice, asking for leave).
 */
final class ModuleTriggers implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private Runner $runner, private TenantContextManager $tenancy, private ClientDirectory $clients, private People $people, private PurchaseDocuments $purchases) {}

    /**
     * Which event goes to which method. Registered with Event::listen (not a subscriber), so nothing
     * is built until an event actually arrives.
     *
     * @return array<class-string, string>
     */
    public static function events(): array
    {
        return [
            InvoiceIssued::class => 'invoiceIssued',
            PaymentReceived::class => 'paymentReceived',
            InvoiceOverdue::class => 'invoiceOverdue',
            QuoteAccepted::class => 'quoteAccepted',
            ExpenseSubmitted::class => 'expenseSubmitted',
            ExpenseApproved::class => 'expenseApproved',
            LeaveRequested::class => 'leaveRequested',
            SupplierInvoiceConfirmed::class => 'supplierInvoiceConfirmed',
            GoodsReceived::class => 'goodsReceived',
            TimesheetApproved::class => 'timesheetApproved',
            DealWon::class => 'dealWon',
            ClientAdded::class => 'clientAdded',
            PayRunFinalised::class => 'payRunFinalised',
            TimeTargetMissed::class => 'timeTargetMissed',
            VariationApproved::class => 'variationApproved',
        ];
    }

    public function invoiceIssued(InvoiceIssued $e): void
    {
        if ($e->kind !== 'invoice') {
            return;
        }
        $client = $e->clientId !== null ? $this->inGroup($e->groupId, fn (): ?string => $this->clients->names([$e->clientId])[$e->clientId] ?? null) : null;
        $this->start('invoice.issued', $e->groupId, $e->companyId, ['number' => $e->number, 'client' => $client] + self::money($e->totalMinor),
            "Invoice {$e->number} issued".($client !== null ? " to {$client}" : ''), $e->invoiceId);
    }

    public function paymentReceived(PaymentReceived $e): void
    {
        $this->start('payment.received', $e->groupId, $e->companyId, ['paid_in_full' => $e->paidInFull ? 'yes' : 'no', 'method' => $e->method] + self::money($e->amountMinor),
            'Payment of R '.number_format($e->amountMinor / 100, 2, '.', ' ').' received', $e->paymentId);
    }

    public function invoiceOverdue(InvoiceOverdue $e): void
    {
        $this->start('invoice.overdue', $e->groupId, $e->companyId, ['number' => $e->number, 'client' => $e->clientName] + self::money($e->owedMinor),
            "Invoice {$e->number} is overdue".($e->clientName !== null ? " ({$e->clientName})" : ''), $e->invoiceId);
    }

    public function quoteAccepted(QuoteAccepted $e): void
    {
        $this->start('quote.accepted', $e->groupId, $e->companyId, ['number' => $e->number] + self::money($e->totalMinor), "Quote {$e->number} accepted", $e->quoteId);
    }

    public function expenseSubmitted(ExpenseSubmitted $e): void
    {
        $this->start('expense.submitted', $e->groupId, $e->companyId, ['category' => $e->category, 'person' => $e->person] + self::money($e->totalMinor),
            "Expense claim: {$e->person}, R ".number_format($e->totalMinor / 100, 2, '.', ' '), $e->claimId);
    }

    public function expenseApproved(ExpenseApproved $e): void
    {
        $this->start('expense.approved', $e->groupId, $e->companyId, ['category' => $e->category] + self::money($e->totalMinor), 'Expense claim approved: '.$e->memo, $e->claimId);
    }

    public function leaveRequested(LeaveRequested $e): void
    {
        $this->start('leave.requested', $e->groupId, $e->companyId, ['days' => $e->days, 'type' => $e->type, 'person' => $e->person, 'approved_already' => $e->approvedAlready ? 'yes' : 'no'],
            "Leave: {$e->person} asked for {$e->days} ".($e->days === 1.0 ? 'day' : 'days')." of {$e->type}", $e->requestId);
    }

    public function supplierInvoiceConfirmed(SupplierInvoiceConfirmed $e): void
    {
        $doc = $this->inGroup($e->groupId, fn (): ?array => $this->purchases->document($e->invoiceId));
        $supplier = is_array($doc) ? ($doc['supplier_name'] ?? ($doc['supplier']['name'] ?? null)) : null;
        $supplier = is_string($supplier) ? $supplier : null;
        $this->start('supplier_invoice.confirmed', $e->groupId, $e->companyId, ['supplier' => $supplier] + self::money($e->totalMinor),
            'Supplier invoice confirmed'.($supplier !== null ? ": {$supplier}" : ''), $e->invoiceId);
    }

    public function goodsReceived(GoodsReceived $e): void
    {
        $facts = ['complete' => $e->complete ? 'yes' : 'no'] + self::money($e->valueMinor);
        if ($e->jobId !== null) {
            $this->runner->trigger('goods.received', $e->groupId, $e->companyId, $e->jobId, $facts);

            return;
        }
        $this->start('goods.received', $e->groupId, $e->companyId, $facts, 'Ordered goods arrived', $e->receiptId);
    }

    public function timesheetApproved(TimesheetApproved $e): void
    {
        $person = $this->inGroup($e->groupId, fn (): ?string => $this->people->names([$e->userId])[$e->userId] ?? null) ?? 'Someone';
        $this->start('timesheet.approved', $e->groupId, $e->companyId, ['hours' => round($e->totalMinutes / 60, 1), 'person' => $person],
            "Timesheet approved: {$person}, week of {$e->weekStart}", $e->sheetId);
    }

    public function dealWon(DealWon $e): void
    {
        $this->start('deal.won', $e->groupId, $e->companyId, ['name' => $e->name] + self::money($e->valueMinor), "Deal won: {$e->name}", $e->dealId);
    }

    public function clientAdded(ClientAdded $e): void
    {
        if ($e->companyId === null) {
            return; // a client shared by the whole group: no one company's workflows
        }
        $this->start('client.added', $e->groupId, $e->companyId, ['name' => $e->name], "New client: {$e->name}", $e->clientId);
    }

    public function payRunFinalised(PayRunFinalised $e): void
    {
        $this->start('payrun.finalised', $e->groupId, $e->companyId, ['label' => $e->label] + self::money($e->netMinor), "Pay run finalised: {$e->label}", $e->runId);
    }

    public function timeTargetMissed(TimeTargetMissed $e): void
    {
        $this->runner->trigger('time_target.missed', $e->groupId, $e->companyId, $e->jobId, ['kind' => $e->kind, 'level' => $e->level]);
    }

    public function variationApproved(VariationApproved $e): void
    {
        $this->runner->trigger('variation.approved', $e->groupId, $e->companyId, $e->jobId, self::money($e->amountMinor));
    }

    /** @param array<string, mixed> $facts */
    private function start(string $event, string $groupId, string $companyId, array $facts, string $title, string $sourceId): void
    {
        $this->runner->triggerFromModule($event, $groupId, $companyId, array_filter($facts, fn (mixed $v): bool => $v !== null), $title, $sourceId);
    }

    /** @return array{amount: float, amount_cents: int} */
    private static function money(int $cents): array
    {
        return ['amount' => Triggers::rand($cents), 'amount_cents' => $cents];
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function inGroup(string $groupId, \Closure $work): mixed
    {
        return $this->tenancy->run(new TenantContext($groupId), $work);
    }
}
