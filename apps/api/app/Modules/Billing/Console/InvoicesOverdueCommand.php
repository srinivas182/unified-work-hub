<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Events\InvoiceOverdue;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\Payments;
use App\Modules\Billing\Services\Quotes;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Console\Command;

/**
 * Runs by itself each morning (R4): invoices whose due date was yesterday
 * and still have money owed become "overdue" once, so a workflow can start
 * (remind the client, tell finance, escalate).
 */
final class InvoicesOverdueCommand extends Command
{
    protected $signature = 'billing:overdue';

    protected $description = 'Say which invoices became overdue yesterday, so workflows can act on them';

    public function handle(Organisations $organisations, TenantContextManager $tenancy): int
    {
        $yesterday = Quotes::today()->subDay()->toDateString();
        $count = 0;
        foreach ($organisations->groupIdsOnThisServer() as $groupId) {
            $tenancy->run(new TenantContext($groupId), function () use ($groupId, $yesterday, &$count): void {
                Invoice::query()->where('kind', Invoice::INVOICE)->where('status', Invoice::ISSUED)->whereDate('due_on', $yesterday)
                    ->each(function (Invoice $invoice) use ($groupId, &$count): void {
                        $owed = Payments::balance($invoice);
                        if ($owed > 0) {
                            InvoiceOverdue::dispatch($groupId, $invoice->company_id, $invoice->id, (string) $invoice->number, $owed, is_string($invoice->bill_to['name'] ?? null) ? $invoice->bill_to['name'] : null);
                            $count++;
                        }
                    });
            });
        }
        $this->info("{$count} invoices became overdue.");

        return self::SUCCESS;
    }
}
