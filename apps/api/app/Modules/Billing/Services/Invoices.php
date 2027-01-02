<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Events\InvoiceDeleted;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Billing\Models\Item;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAttempt;
use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Models\QuoteLine;
use App\Modules\Billing\Models\RecurringInvoice;
use App\Modules\Billing\Models\Reminder;
use App\Modules\Billing\Models\ReminderDue;
use App\Modules\Billing\Permissions;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Contracts\InputVat;
use App\Support\Http\ProblemException;
use App\Support\Money\Vat;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Invoices and credit notes (Sprint 22C, ADR-0048). Drafts change freely and
 * have no number; issuing gives the next number for the company and locks
 * the document. Mistakes are fixed with a credit note, never by editing.
 *
 * @phpstan-type Line array{kind: string, description: string, item_id: string|null, quantity_milli: int, unit: string|null, unit_price_minor: int, discount_bp: int, vat_code: string, deposit_invoice_id?: string|null, fixed?: array{net_minor: int, vat_minor: int, total_minor: int, vat_rate_bp: int}}
 */
final readonly class Invoices
{
    /** SARS: above this (VAT included) a full tax invoice, with the buyer's details, is needed. */
    public const FULL_TAX_INVOICE_FROM_MINOR = 500000;

    public function __construct(
        private InputVat $inputVat,
        private BillingAccess $access,
        private BillingSettings $settings,
        private Numbering $numbering,
        private Quotes $quotes,
        private ClientDirectory $clients,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
        private Organisations $organisations,
        private DocumentPdf $pdf,
        private PaymentReminders $reminders,
    ) {}

    /**
     * @param  array{kind?: string|null, status?: string|null, client_id?: string|null, q?: string|null}  $filter
     * @return array{invoices: list<array<string, mixed>>, can_manage: bool}
     */
    public function list(string $companyId, array $filter): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s invoices.');
        $kind = $filter['kind'] ?? null;
        $status = $filter['status'] ?? null;
        $client = $filter['client_id'] ?? null;
        $q = trim((string) ($filter['q'] ?? ''));
        $rows = Invoice::query()->where('company_id', $companyId)
            ->when($kind !== null, fn ($query) => $query->where('kind', $kind))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($client !== null, fn ($query) => $query->where('client_id', $client))
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $query->where(fn ($w) => $w->where('number', 'ilike', $like)->orWhere('title', 'ilike', $like)->orWhereRaw("bill_to->>'name' ilike ?", [$like]));
            })
            ->orderByRaw("status = 'draft' desc")->orderByDesc('issued_on')->orderByDesc('created_at')->limit(300)->get();
        $credited = $this->creditedTotals(array_values($rows->where('kind', Invoice::INVOICE)->pluck('id')->all()));
        $paid = array_map('intval', Payment::query()->whereIn('invoice_id', $rows->pluck('id')->all())->groupBy('invoice_id')
            ->selectRaw('invoice_id, sum(amount_minor) as s')->pluck('s', 'invoice_id')->all());
        $today = Quotes::today();

        return [
            'invoices' => array_values($rows->map(fn (Invoice $i): array => [
                'id' => $i->id, 'kind' => $i->kind, 'number' => $i->number, 'status' => $i->status, 'title' => $i->title,
                'bill_to_name' => $i->bill_to['name'] ?? null, 'client_id' => $i->client_id,
                'issued_on' => $i->issued_on->toDateString(), 'due_on' => $i->due_on?->toDateString(),
                'total_minor' => $i->total_minor, 'credited_minor' => $credited[$i->id] ?? 0, 'paid_minor' => $paid[$i->id] ?? 0,
                'is_deposit' => $i->is_deposit, 'recurring_id' => $i->recurring_id,
                'overdue' => $i->kind === Invoice::INVOICE && $i->status === Invoice::ISSUED && $i->due_on !== null && $i->due_on->lt($today)
                    && ($credited[$i->id] ?? 0) + ($paid[$i->id] ?? 0) < $i->total_minor,
            ])->all()),
            'can_manage' => $this->access->can(Permissions::MANAGE, $companyId),
        ];
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        return $this->present($this->find($id));
    }

    /** @return array<string, mixed> a blank draft invoice */
    public function create(string $companyId, ?string $clientId): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t write invoices for this company.');
        if ($clientId !== null && ! $this->clients->exists($clientId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a client from your list.');
        }
        $invoice = $this->newDraft($companyId, Invoice::INVOICE, ['client_id' => $clientId,
            'bill_to' => $clientId !== null ? $this->quotes->rememberedBillTo($companyId, $clientId) : []]);
        $this->audit->record('billing.invoice.created', 'invoice', $invoice->id, $companyId, ['after' => ['kind' => 'invoice']]);

        return $this->present($invoice);
    }

    /**
     * The invoice for an accepted quote: the lines the client chose, the
     * client and the deal; today's date and the company's due days.
     *
     * @return array<string, mixed>
     */
    public function fromQuote(string $quoteId): array
    {
        $quote = $this->quotes->find($quoteId);
        $this->access->assert(Permissions::MANAGE, $quote->company_id, 'You can’t write invoices for this company.');
        if ($quote->status !== Quote::ACCEPTED) {
            throw new ProblemException(409, 'not-accepted', 'Not accepted yet', 'Only an accepted quote can be turned into an invoice.');
        }
        if ($quote->invoice_id !== null) {
            throw new ProblemException(409, 'already-invoiced', 'Already invoiced', 'This quote already has an invoice.');
        }
        $invoice = DB::transaction(function () use ($quote): Invoice {
            // Two presses at once: lock the quote and check again, so it gets one final invoice.
            $quote = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            if ($quote->invoice_id !== null) {
                throw new ProblemException(409, 'already-invoiced', 'Already invoiced', 'This quote already has an invoice.');
            }
            $draftDeposit = collect(Deposits::forQuote($quote->id))->first(fn (Invoice $d): bool => $d->status === Invoice::DRAFT);
            if ($draftDeposit instanceof Invoice) {
                throw new ProblemException(409, 'deposit-draft', 'Finish the deposit first', 'There’s a deposit invoice for this quote that isn’t issued yet. Issue it or remove it, then make the final invoice.');
            }
            $invoice = $this->newDraft($quote->company_id, Invoice::INVOICE, [
                'client_id' => $quote->client_id, 'deal_id' => $quote->deal_id, 'quote_id' => $quote->id, 'bill_to' => $quote->bill_to,
                'title' => $quote->title, 'prices_include_vat' => $quote->prices_include_vat, 'notes' => $quote->notes,
            ]);
            $lines = QuoteLine::query()->where('quote_id', $quote->id)->orderBy('position')->get()
                ->filter(fn (QuoteLine $l): bool => ! $l->optional || $l->selected)
                ->map(fn (QuoteLine $l): array => self::lineOf($l))->values()->all();
            $this->writeLines($invoice, self::withDeposits($invoice, array_values($lines)));
            $quote->forceFill(['invoice_id' => $invoice->id])->save();
            $this->audit->record('billing.invoice.created', 'invoice', $invoice->id, $quote->company_id, ['after' => ['from_quote' => $quote->number]]);

            return $invoice;
        });

        return $this->present($invoice->refresh());
    }

    /**
     * "Ask for a deposit" on an accepted quote (ADR-0171): a draft deposit invoice for a share
     * of the quote (a percentage, or an amount VAT included), split over its kinds of VAT.
     * Deposits can't add up to more than the quote, and can't be added once the final
     * invoice is made (it takes them off).
     *
     * @return array<string, mixed>
     */
    public function deposit(string $quoteId, ?int $percentBp, ?int $amountMinor): array
    {
        $quote = $this->quotes->find($quoteId);
        $this->access->assert(Permissions::MANAGE, $quote->company_id, 'You can’t write invoices for this company.');
        if ($quote->status !== Quote::ACCEPTED) {
            throw new ProblemException(409, 'not-accepted', 'Not accepted yet', 'Ask for a deposit once the client has accepted the quote.');
        }
        $totals = Deposits::quoteTotals($quote);
        $all = array_sum($totals);
        if ($all <= 0) {
            throw new ProblemException(422, 'nothing-to-deposit', 'Nothing to take a deposit on', 'This quote has no amounts on it.');
        }
        $amount = $percentBp !== null ? intdiv(2 * $all * $percentBp + 10000, 20000) : (int) $amountMinor;
        $invoice = DB::transaction(function () use ($quote, $totals, $all, $amount, $percentBp): Invoice {
            // Two presses at once: lock the quote, then add up what's already asked for.
            $quote = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            if ($quote->invoice_id !== null) {
                throw new ProblemException(409, 'already-invoiced', 'The final invoice is made', 'This quote already has its final invoice, so a deposit can’t be added. Change the final invoice instead.');
            }
            $left = $all - Deposits::askedFor($quote->id);
            if ($amount <= 0) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'The deposit must be more than R 0.');
            }
            if ($amount > $left) {
                throw new ProblemException(422, 'too-much-deposit', 'More than is left on the quote', 'That’s more than what’s left on the quote ('.self::rand($left).'). Ask for less.');
            }
            $invoice = $this->newDraft($quote->company_id, Invoice::INVOICE, [
                'client_id' => $quote->client_id, 'deal_id' => $quote->deal_id, 'quote_id' => $quote->id, 'bill_to' => $quote->bill_to, 'is_deposit' => true,
                'title' => mb_substr('Deposit'.($quote->title !== null && $quote->title !== '' ? ': '.$quote->title : ' for quote '.$quote->number), 0, 160),
                // VAT-included prices: each line's total is exactly its share of the deposit.
                'prices_include_vat' => true,
            ]);
            $this->writeLines($invoice, Deposits::depositLines($quote, Deposits::split($amount, $totals), $percentBp));
            $this->audit->record('billing.invoice.created', 'invoice', $invoice->id, $quote->company_id, ['after' => ['deposit_for' => $quote->number, 'total_minor' => $invoice->total_minor]]);

            return $invoice;
        });

        return $this->present($invoice->refresh());
    }

    /**
     * A draft from a repeat schedule (ADR-0171), dated $issuedOn and due the schedule's days later.
     * Runs as the person who set the schedule up, so their access still counts.
     */
    public function draftFromSchedule(RecurringInvoice $schedule, Carbon $issuedOn): Invoice
    {
        $this->access->assert(Permissions::MANAGE, $schedule->company_id, 'The person who set up this repeat can no longer write invoices for this company.');
        $clientId = $schedule->client_id !== null && $this->clients->exists($schedule->client_id) ? $schedule->client_id : null;
        $invoice = $this->newDraft($schedule->company_id, Invoice::INVOICE, [
            'client_id' => $clientId, 'bill_to' => $schedule->bill_to, 'title' => $schedule->title, 'prices_include_vat' => $schedule->prices_include_vat,
            'notes' => $schedule->notes, 'terms' => $schedule->terms, 'issued_on' => $issuedOn->toDateString(),
            'due_on' => $issuedOn->copy()->addDays($schedule->due_days)->toDateString(), 'recurring_id' => $schedule->id,
        ]);
        $lines = $schedule->lines;
        $known = Item::query()->where('company_id', $schedule->company_id)->whereIn('id', array_values(array_filter(array_column($lines, 'item_id'))))->pluck('id')->all();
        foreach ($lines as $i => $line) {
            if ($line['item_id'] !== null && ! in_array($line['item_id'], $known, true)) {
                $lines[$i]['item_id'] = null;
            }
        }
        $this->writeLines($invoice, array_values($lines));
        $this->audit->record('billing.invoice.created', 'invoice', $invoice->id, $schedule->company_id, ['after' => ['from' => 'repeat', 'recurring_id' => $schedule->id]]);

        return $invoice->refresh();
    }

    /**
     * Saves a draft's details and lines (same shape as a quote, with due_on).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function save(string $id, array $data): array
    {
        $invoice = $this->find($id);
        $this->access->assert(Permissions::MANAGE, $invoice->company_id, 'You can’t change this company’s invoices.');
        $this->assertDraft($invoice);
        if (isset($data['lock_version']) && (int) $data['lock_version'] !== $invoice->lock_version) {
            throw new ProblemException(409, 'conflict', 'Changed by someone else', 'Someone else changed this invoice while you were working. Reload to see their changes.');
        }
        $clientId = array_key_exists('client_id', $data) ? ($data['client_id'] !== null ? (string) $data['client_id'] : null) : $invoice->client_id;
        if ($clientId !== null && ! $this->clients->exists($clientId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a client from your list.');
        }
        $settings = $this->settings->for($invoice->company_id);
        DB::transaction(function () use ($invoice, $data, $clientId, $settings): void {
            $billTo = array_key_exists('bill_to', $data) ? Quotes::cleanBillTo((array) $data['bill_to']) : $invoice->bill_to;
            $invoice->fill([
                'client_id' => $clientId, 'bill_to' => $billTo,
                'title' => array_key_exists('title', $data) ? $data['title'] : $invoice->title,
                'issued_on' => $data['issued_on'] ?? $invoice->issued_on,
                'due_on' => array_key_exists('due_on', $data) ? $data['due_on'] : $invoice->due_on,
                'prices_include_vat' => (bool) ($data['prices_include_vat'] ?? $invoice->prices_include_vat),
                'vat_registered' => $settings->vat_registered === true,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $invoice->notes,
                'terms' => array_key_exists('terms', $data) ? $data['terms'] : $invoice->terms,
                'credit_reason' => $invoice->kind === Invoice::CREDIT_NOTE && array_key_exists('credit_reason', $data) ? $data['credit_reason'] : $invoice->credit_reason,
                'updated_by' => $this->access->userId(), 'lock_version' => $invoice->lock_version + 1,
            ])->save();
            if (array_key_exists('lines', $data)) {
                $lines = array_map(function (array $l): array {
                    $clean = Quotes::cleanLine($l);
                    unset($clean['optional'], $clean['selected']);

                    return $clean;
                }, array_values((array) $data['lines']));
                $known = Item::query()->where('company_id', $invoice->company_id)->whereIn('id', array_values(array_filter(array_column($lines, 'item_id'))))->pluck('id')->all();
                foreach ($lines as $i => $line) {
                    if ($line['item_id'] !== null && ! in_array($line['item_id'], $known, true)) {
                        $lines[$i]['item_id'] = null;
                    }
                }
                $this->writeLines($invoice, self::withDeposits($invoice, $lines));
            } else {
                $this->writeLines($invoice, self::withDeposits($invoice, array_values(InvoiceLine::query()->where('invoice_id', $invoice->id)->orderBy('position')->get()
                    ->map(fn (InvoiceLine $l): array => self::lineOf($l))->all())));
            }
            if ($clientId !== null && $billTo !== [] && $invoice->kind === Invoice::INVOICE) {
                $this->quotes->rememberBillTo($invoice->company_id, $clientId, $billTo);
            }
        });

        return $this->present($invoice->refresh());
    }

    /**
     * Issues a draft: the next number for the company, locked from now on.
     * A tax invoice over R5 000 needs the client's name and address (SARS).
     * A credit note can't take off more than is left on its invoice.
     *
     * @return array<string, mixed>
     */
    public function issue(string $id): array
    {
        $invoice = $this->find($id);
        $this->access->assert(Permissions::MANAGE, $invoice->company_id, 'You can’t issue this company’s invoices.');
        $this->assertDraft($invoice);
        $settings = $this->settings->for($invoice->company_id);
        // Two presses (or two people) at once: lock the invoice (and, for a credit note, the
        // invoice it credits, first) and check everything again, so it's numbered once.
        DB::transaction(function () use (&$invoice, $settings): void {
            if ($invoice->kind === Invoice::CREDIT_NOTE && $invoice->credited_invoice_id !== null) {
                Invoice::query()->whereKey($invoice->credited_invoice_id)->lockForUpdate()->first();
            }
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($invoice);
            $this->assertReadyToIssue($invoice);
            $credit = $invoice->kind === Invoice::CREDIT_NOTE;
            $number = $this->numbering->next($invoice->company_id, $credit ? 'credit_note' : 'invoice', $credit ? ($settings->credit_prefix ?? 'CN-') : ($settings->invoice_prefix ?? 'INV-'));
            $invoice->forceFill(['number' => $number, 'status' => Invoice::ISSUED, 'issued_at' => Carbon::now(), 'issued_by' => $this->access->userId(),
                'lock_version' => $invoice->lock_version + 1])->save();
            $this->audit->record('billing.invoice.issued', 'invoice', $invoice->id, $invoice->company_id, ['after' => ['number' => $number, 'total_minor' => $invoice->total_minor]]);
            $sign = $credit ? -1 : 1;
            $group = (string) $this->tenancy->current()?->groupId;
            if (! $credit) {
                DB::afterCommit(fn () => $this->reminders->schedule($invoice->refresh()));
            } else {
                $original = Invoice::query()->find($invoice->credited_invoice_id);
                if ($original instanceof Invoice) {
                    DB::afterCommit(fn () => $this->reminders->schedule($original));
                }
            }
            DB::afterCommit(fn () => InvoiceIssued::dispatch($group, $invoice->company_id, $invoice->id, $invoice->kind, $number, $invoice->issued_on->toDateString(),
                $invoice->client_id, $sign * $invoice->subtotal_minor, $sign * $invoice->vat_minor, $sign * $invoice->total_minor));
        });

        return $this->present($invoice->refresh());
    }

    /** What SARS and the books need before a draft gets its number. Call with the rows locked. */
    private function assertReadyToIssue(Invoice $invoice): void
    {
        $lines = InvoiceLine::query()->where('invoice_id', $invoice->id)->where('kind', 'item')->count();
        $name = trim((string) ($invoice->bill_to['name'] ?? ''));
        if ($lines === 0 || $name === '') {
            throw new ProblemException(422, 'not-ready', 'Not ready yet', 'Add who it’s for and at least one line before issuing it.');
        }
        if ($invoice->total_minor < 0) {
            throw new ProblemException(422, 'below-nil', 'The deposits are more than this invoice', 'The deposits taken off come to more than the lines on this invoice. Add the rest of the work, or credit the deposit instead.');
        }
        if ($invoice->vat_registered && $invoice->kind === Invoice::INVOICE && $invoice->total_minor > self::FULL_TAX_INVOICE_FROM_MINOR && trim((string) ($invoice->bill_to['address'] ?? '')) === '') {
            throw new ProblemException(422, 'full-tax-invoice', 'The client’s address is needed', 'A tax invoice over R5 000 needs the client’s address (and their VAT number if they’re registered). Add it under “Bill to”.');
        }
        if ($invoice->kind === Invoice::CREDIT_NOTE) {
            if ($invoice->credit_reason === null || trim($invoice->credit_reason) === '') {
                throw new ProblemException(422, 'not-ready', 'Give a reason', 'Say why you’re giving this credit, for example “Two access points returned”.');
            }
            $original = Invoice::query()->find($invoice->credited_invoice_id);
            $left = $original instanceof Invoice ? $original->total_minor - ($this->creditedTotals([$original->id])[$original->id] ?? 0) : 0;
            if ($invoice->total_minor > $left) {
                throw new ProblemException(422, 'too-much-credit', 'More than is left', 'This credit note is more than what’s left on the invoice ('.self::rand($left).'). Lower the amounts.');
            }
        }
    }

    /**
     * A draft credit note for an issued invoice, with its lines to reduce.
     *
     * @return array<string, mixed>
     */
    public function credit(string $invoiceId, ?string $reason): array
    {
        $original = $this->find($invoiceId);
        $this->access->assert(Permissions::MANAGE, $original->company_id, 'You can’t write credit notes for this company.');
        if ($original->kind !== Invoice::INVOICE || $original->status !== Invoice::ISSUED) {
            throw new ProblemException(409, 'not-issued', 'Not an issued invoice', 'Credit notes are for issued invoices. A draft can simply be changed.');
        }
        if ($original->is_deposit && $original->quote_id !== null) {
            $final = Quote::query()->whereKey($original->quote_id)->value('invoice_id');
            if (is_string($final)) {
                throw new ProblemException(409, 'deposit-taken-off', 'Already taken off the final invoice', 'The quote’s final invoice already takes this deposit off. Change that invoice while it’s a draft, or credit it instead.');
            }
        }
        $note = DB::transaction(function () use ($original, $reason): Invoice {
            $note = $this->newDraft($original->company_id, Invoice::CREDIT_NOTE, [
                'credited_invoice_id' => $original->id, 'credit_reason' => $reason, 'client_id' => $original->client_id, 'deal_id' => $original->deal_id,
                'bill_to' => $original->bill_to, 'title' => $original->title, 'prices_include_vat' => $original->prices_include_vat, 'due_on' => null, 'terms' => null,
            ]);
            $this->writeLines($note, array_values(InvoiceLine::query()->where('invoice_id', $original->id)->orderBy('position')->get()
                ->map(fn (InvoiceLine $l): array => self::lineOf($l))->all()));
            $this->audit->record('billing.invoice.created', 'invoice', $note->id, $original->company_id, ['after' => ['kind' => 'credit_note', 'for' => $original->number]]);

            return $note;
        });

        return $this->present($note->refresh());
    }

    /**
     * A draft invoice started by another module (Sprint 24C), e.g. billable hours.
     *
     * @param  list<array{description: string, quantity_milli: int, unit: string|null, unit_price_minor: int}>  $lines
     * @return array{id: string, number: string|null}
     */
    public function draftFor(string $companyId, ?string $clientId, string $title, array $lines): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t write invoices for this company.');
        if ($clientId !== null && ! $this->clients->exists($clientId)) {
            $clientId = null;
        }
        $invoice = DB::transaction(function () use ($companyId, $clientId, $title, $lines): Invoice {
            $invoice = $this->newDraft($companyId, Invoice::INVOICE, ['client_id' => $clientId, 'title' => mb_substr($title, 0, 200),
                'bill_to' => $clientId !== null ? $this->quotes->rememberedBillTo($companyId, $clientId) : []]);
            $this->writeLines($invoice, array_map(fn (array $l): array => ['kind' => 'item', 'description' => mb_substr($l['description'], 0, 500), 'item_id' => null,
                'quantity_milli' => $l['quantity_milli'], 'unit' => $l['unit'], 'unit_price_minor' => $l['unit_price_minor'], 'discount_bp' => 0, 'vat_code' => 'standard'], $lines));
            $this->audit->record('billing.invoice.created', 'invoice', $invoice->id, $companyId, ['after' => ['from' => 'hours']]);

            return $invoice;
        });

        return ['id' => $invoice->id, 'number' => $invoice->number];
    }

    public function delete(string $id): void
    {
        $invoice = $this->find($id);
        $this->access->assert(Permissions::MANAGE, $invoice->company_id, 'You can’t remove this company’s invoices.');
        $this->assertDraft($invoice);
        Quote::query()->where('invoice_id', $invoice->id)->update(['invoice_id' => null]);
        InvoiceDeleted::dispatch($invoice->group_id, $invoice->company_id, $invoice->id);
        $this->audit->record('billing.invoice.deleted', 'invoice', $invoice->id, $invoice->company_id, ['before' => ['kind' => $invoice->kind, 'total_minor' => $invoice->total_minor]]);
        $invoice->delete();
    }

    /** @return array{0: string, 1: string} */
    public function pdfFor(string $id): array
    {
        $invoice = $this->find($id);
        $brand = $this->organisations->mailBrand($invoice->company_id);
        $credited = $invoice->credited_invoice_id !== null ? Invoice::query()->whereKey($invoice->credited_invoice_id)->value('number') : null;
        $label = $invoice->kind === Invoice::CREDIT_NOTE ? 'Credit note' : 'Invoice';

        return ["{$label} ".($invoice->number ?? 'draft').'.pdf', $this->pdf->invoice($invoice, $this->settings->for($invoice->company_id),
            ['name' => $brand->name, 'color' => $brand->toView()['color']], is_string($credited) ? $credited : null)];
    }

    /**
     * Output VAT for a period: issued invoices less credit notes, by VAT kind,
     * with every document listed (Sprint 22C). Supplier invoices (input VAT)
     * join in Sprint 23C.
     *
     * @return array{from: string, to: string, by_code: list<array{vat_code: string, net_minor: int, vat_minor: int}>, totals: array{net_minor: int, vat_minor: int, total_minor: int}, documents: list<array<string, mixed>>}
     */
    public function vatSummary(string $companyId, string $from, string $to): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s VAT.');
        $docs = Invoice::query()->where('company_id', $companyId)->where('status', Invoice::ISSUED)
            ->whereBetween('issued_on', [$from, $to])->orderBy('issued_on')->orderBy('number')->get();
        $ids = $docs->pluck('id')->all();
        $kinds = $docs->pluck('kind', 'id')->all();
        $byCode = [];
        foreach (InvoiceLine::query()->whereIn('invoice_id', $ids)->where('kind', 'item')->get() as $l) {
            $sign = ($kinds[$l->invoice_id] ?? Invoice::INVOICE) === Invoice::CREDIT_NOTE ? -1 : 1;
            $byCode[$l->vat_code] ??= ['vat_code' => $l->vat_code, 'net_minor' => 0, 'vat_minor' => 0];
            $byCode[$l->vat_code]['net_minor'] += $sign * $l->net_minor;
            $byCode[$l->vat_code]['vat_minor'] += $sign * $l->vat_minor;
        }
        $order = ['standard' => 0, 'zero' => 1, 'exempt' => 2, 'none' => 3];
        uasort($byCode, fn (array $a, array $b): int => ($order[$a['vat_code']] ?? 9) <=> ($order[$b['vat_code']] ?? 9));
        $documents = array_values($docs->map(function (Invoice $i): array {
            $sign = $i->kind === Invoice::CREDIT_NOTE ? -1 : 1;

            return ['id' => $i->id, 'kind' => $i->kind, 'number' => $i->number, 'issued_on' => $i->issued_on->toDateString(), 'client' => $i->bill_to['name'] ?? null,
                'client_vat_number' => $i->bill_to['vat_number'] ?? null, 'net_minor' => $sign * $i->subtotal_minor, 'vat_minor' => $sign * $i->vat_minor, 'total_minor' => $sign * $i->total_minor];
        })->all());
        $input = $this->inputVat->forPeriod($companyId, $from, $to);

        return [
            'from' => $from, 'to' => $to, 'by_code' => array_values($byCode),
            'totals' => ['net_minor' => array_sum(array_column($documents, 'net_minor')), 'vat_minor' => array_sum(array_column($documents, 'vat_minor')), 'total_minor' => array_sum(array_column($documents, 'total_minor'))],
            'documents' => $documents,
            // VAT paid on confirmed supplier invoices (Sprint 23C), and what's left to pay SARS.
            'input' => $input,
            'vat_to_pay_minor' => array_sum(array_column($documents, 'vat_minor')) - $input['totals']['vat_minor'],
        ];
    }

    public function find(string $id): Invoice
    {
        $invoice = Invoice::query()->whereIn('company_id', $this->access->companies(Permissions::VIEW))->find($id);

        return $invoice instanceof Invoice ? $invoice : throw new ProblemException(404, 'not-found', 'Not found', 'That invoice doesn’t exist.');
    }

    /** @param array<string, mixed> $fields */
    private function newDraft(string $companyId, string $kind, array $fields): Invoice
    {
        $settings = $this->settings->for($companyId);
        $today = Quotes::today();

        return Invoice::query()->create(array_merge([
            'company_id' => $companyId, 'kind' => $kind, 'status' => Invoice::DRAFT, 'issued_on' => $today,
            'due_on' => $kind === Invoice::INVOICE ? $today->copy()->addDays($settings->invoice_due_days ?? 30) : null,
            'prices_include_vat' => $settings->prices_include_vat, 'vat_registered' => $settings->vat_registered === true, 'currency' => 'ZAR',
            'terms' => $kind === Invoice::INVOICE ? $settings->invoice_terms : null, 'lock_version' => 1,
            'created_by' => $this->access->userId(), 'updated_by' => $this->access->userId(), 'bill_to' => [],
        ], $fields));
    }

    /**
     * Lines with `fixed` amounts ("Less deposit paid" lines, ADR-0171) keep them exactly; every other line's VAT is worked out.
     *
     * @param  list<Line>|null  $lines
     */
    private function writeLines(Invoice $invoice, ?array $lines): void
    {
        $lines ??= array_values(InvoiceLine::query()->where('invoice_id', $invoice->id)->orderBy('position')->get()->map(fn (InvoiceLine $l): array => self::lineOf($l))->all());
        InvoiceLine::query()->where('invoice_id', $invoice->id)->delete();
        $worked = [];
        foreach ($lines as $i => $line) {
            $fixed = $line['fixed'] ?? null;
            unset($line['fixed']);
            $vat = $fixed !== null
                ? ['vat_code' => $line['vat_code'], 'vat_rate_bp' => $fixed['vat_rate_bp'], 'net_minor' => $fixed['net_minor'], 'vat_minor' => $fixed['vat_minor'], 'total_minor' => $fixed['total_minor']]
                : Vat::line($line, $invoice->vat_registered, $invoice->prices_include_vat);
            $worked[] = $vat;
            InvoiceLine::query()->create(array_merge(['company_id' => $invoice->company_id, 'invoice_id' => $invoice->id, 'position' => $i], $line, $vat));
        }
        $totals = Vat::totals($worked);
        $invoice->fill(['subtotal_minor' => $totals['subtotal_minor'], 'vat_minor' => $totals['vat_minor'], 'total_minor' => $totals['total_minor']])->save();
    }

    /** @return Line */
    private static function lineOf(QuoteLine|InvoiceLine $l): array
    {
        $line = ['kind' => $l->kind, 'description' => $l->description, 'item_id' => $l->item_id, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit,
            'unit_price_minor' => $l->unit_price_minor, 'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code === 'none' ? 'standard' : $l->vat_code];
        if ($l instanceof InvoiceLine && $l->deposit_invoice_id !== null) {
            $line['vat_code'] = $l->vat_code;
            $line['deposit_invoice_id'] = $l->deposit_invoice_id;
            $line['fixed'] = ['net_minor' => $l->net_minor, 'vat_minor' => $l->vat_minor, 'total_minor' => $l->total_minor, 'vat_rate_bp' => $l->vat_rate_bp];
        }

        return $line;
    }

    /**
     * A final invoice for a quote takes its deposits off (ADR-0171): the lines without the old
     * "Less deposit" lines, then those lines worked out again from the deposits as they are now.
     *
     * @param  list<Line>  $lines
     * @return list<Line>
     */
    private static function withDeposits(Invoice $invoice, array $lines): array
    {
        if ($invoice->kind !== Invoice::INVOICE || $invoice->is_deposit || $invoice->quote_id === null) {
            return $lines;
        }
        $own = array_values(array_filter($lines, static fn (array $l): bool => ($l['deposit_invoice_id'] ?? null) === null));

        return [...$own, ...Deposits::deductionLines($invoice->quote_id)];
    }

    /**
     * Issued credit notes per invoice.
     *
     * @param  list<string>  $invoiceIds
     * @return array<string, int>
     */
    private function creditedTotals(array $invoiceIds): array
    {
        if ($invoiceIds === []) {
            return [];
        }

        return array_map('intval', Invoice::query()->where('kind', Invoice::CREDIT_NOTE)->where('status', Invoice::ISSUED)->whereIn('credited_invoice_id', $invoiceIds)
            ->groupBy('credited_invoice_id')->selectRaw('credited_invoice_id, sum(total_minor) as credited')->pluck('credited', 'credited_invoice_id')->all());
    }

    private function assertDraft(Invoice $invoice): void
    {
        if ($invoice->status !== Invoice::DRAFT) {
            throw new ProblemException(409, 'issued', 'Already issued', 'An issued invoice can’t be changed. Make a credit note to correct it.');
        }
    }

    private static function rand(int $minor): string
    {
        return 'R '.number_format($minor / 100, 2, '.', ' ');
    }

    /** @return array<string, mixed> */
    private function present(Invoice $i): array
    {
        $lines = InvoiceLine::query()->where('invoice_id', $i->id)->orderBy('position')->get();
        $totals = Vat::totals(array_values($lines->map(fn (InvoiceLine $l): array => ['vat_code' => $l->vat_code, 'net_minor' => $l->net_minor, 'vat_minor' => $l->vat_minor, 'total_minor' => $l->total_minor])->all()));
        $settings = $this->settings->for($i->company_id);
        $credits = $i->kind === Invoice::INVOICE ? Invoice::query()->where('credited_invoice_id', $i->id)->orderBy('created_at')->get() : collect();
        $creditedMinor = (int) $credits->where('status', Invoice::ISSUED)->sum('total_minor');
        $original = $i->credited_invoice_id !== null ? Invoice::query()->find($i->credited_invoice_id) : null;
        $quoteNumber = $i->quote_id !== null ? Quote::query()->whereKey($i->quote_id)->value('number') : null;
        $repeat = $i->recurring_id !== null ? RecurringInvoice::query()->find($i->recurring_id)
            : RecurringInvoice::query()->where('source_invoice_id', $i->id)->whereIn('status', [RecurringInvoice::ACTIVE, RecurringInvoice::PAUSED])->latest()->first();

        return [
            'id' => $i->id, 'company_id' => $i->company_id, 'kind' => $i->kind, 'number' => $i->number, 'status' => $i->status,
            'client_id' => $i->client_id, 'client_name' => $i->client_id !== null ? ($this->clients->names([$i->client_id])[$i->client_id] ?? null) : null,
            'deal_id' => $i->deal_id, 'quote_id' => $i->quote_id, 'quote_number' => is_string($quoteNumber) ? $quoteNumber : null,
            'bill_to' => array_merge(array_fill_keys(Quotes::BILL_TO, null), $i->bill_to),
            'title' => $i->title, 'issued_on' => $i->issued_on->toDateString(), 'due_on' => $i->due_on?->toDateString(),
            'prices_include_vat' => $i->prices_include_vat, 'vat_registered' => $i->vat_registered, 'currency' => $i->currency,
            'notes' => $i->notes, 'terms' => $i->terms, 'credit_reason' => $i->credit_reason,
            // Batch C (ADR-0171): a deposit invoice, one made by a repeat, and the repeat set up from this one.
            'is_deposit' => $i->is_deposit, 'recurring_id' => $i->recurring_id,
            'repeat' => $repeat instanceof RecurringInvoice ? ['id' => $repeat->id, 'frequency' => $repeat->frequency, 'status' => $repeat->status,
                'next_on' => $repeat->status === RecurringInvoice::ACTIVE ? $repeat->next_on?->toDateString() : null] : null,
            'credited_invoice' => $original instanceof Invoice ? ['id' => $original->id, 'number' => $original->number, 'total_minor' => $original->total_minor] : null,
            'credit_notes' => array_values($credits->map(fn (Invoice $c): array => ['id' => $c->id, 'number' => $c->number, 'status' => $c->status, 'total_minor' => $c->total_minor])->all()),
            'credited_minor' => $creditedMinor, 'balance_minor' => $i->kind === Invoice::INVOICE ? Payments::balance($i) + ($i->status === Invoice::DRAFT ? $i->total_minor : 0) : 0,
            'paid_minor' => (int) Payment::query()->where('invoice_id', $i->id)->sum('amount_minor'),
            'overpaid_minor' => Payments::overpaid($i),
            // Online payments the provider reported with a different amount: finance checks them (R1).
            'to_check' => array_values(PaymentAttempt::query()->where('invoice_id', $i->id)->where('status', 'mismatch')->get()
                ->map(fn (PaymentAttempt $a): array => ['provider' => $a->provider, 'asked_minor' => $a->amount_minor, 'reference' => $a->provider_reference, 'at' => $a->updated_at?->toIso8601String()])->all()),
            'payments' => Payments::forInvoice($i->id),
            'reminders' => array_values(Reminder::query()->where('invoice_id', $i->id)->orderByDesc('sent_at')->limit(10)->get()
                ->map(fn (Reminder $r): array => ['channel' => $r->channel, 'sent_at' => $r->sent_at->toIso8601String(), 'by_hand' => $r->sent_by !== null])->all()),
            'next_reminder_at' => ReminderDue::query()->find($i->id)?->remind_at->toIso8601String(),
            'full_tax_invoice' => $i->vat_registered && $i->total_minor > self::FULL_TAX_INVOICE_FROM_MINOR,
            'lines' => array_values($lines->map(fn (InvoiceLine $l): array => [
                'id' => $l->id, 'kind' => $l->kind, 'description' => $l->description, 'item_id' => $l->item_id, 'quantity_milli' => $l->quantity_milli,
                'unit' => $l->unit, 'unit_price_minor' => $l->unit_price_minor, 'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code,
                'vat_rate_bp' => $l->vat_rate_bp, 'net_minor' => $l->net_minor, 'vat_minor' => $l->vat_minor, 'total_minor' => $l->total_minor,
                'deposit_invoice_id' => $l->deposit_invoice_id,
            ])->all()),
            'totals' => $totals, 'lock_version' => $i->lock_version, 'issued_at' => $i->issued_at?->toIso8601String(),
            'updated_at' => $i->updated_at?->toIso8601String(),
            'company' => $this->settings->present($i->company_id, $settings),
            'can_manage' => $this->access->can(Permissions::MANAGE, $i->company_id),
        ];
    }
}
