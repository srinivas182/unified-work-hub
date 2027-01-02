<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\RecurringInvoice;
use App\Modules\Billing\Models\RecurringRun;
use App\Modules\Billing\Notifications\RepeatInvoiceNews;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Makes the repeating invoices that are due (Batch C, ADR-0171). Runs as the
 * person who set each repeat up, so their access still counts.
 *
 * - Each date is made once: the repeat row is locked while its invoice is
 *   made, and `billing_recurring_runs` is unique per repeat and date, so a
 *   second run of the scheduler (or two servers) can't make it twice.
 * - The invoice uses the ordinary numbering, VAT and `InvoiceIssued` (through
 *   Invoices), so workflows, reminders and the books work as for any invoice.
 * - If finishing it fails a check (for example the client's address is needed
 *   on a tax invoice over R5 000), it's kept as a draft and the person is told.
 * - If the person can't write invoices any more, the repeat pauses and says why.
 * - After a long gap (servers down) it catches up at most a year of dates.
 */
final readonly class RecurringRunner
{
    private const CATCH_UP = 12;

    public function __construct(
        private Invoices $invoices,
        private RecurringInvoices $repeats,
        private InvoiceSending $sending,
        private People $people,
        private Organisations $organisations,
    ) {}

    /** Makes every date that's due for one repeat, up to today. Returns how many invoices it made. */
    public function run(string $repeatId, ?CarbonImmutable $today = null): int
    {
        $today ??= SaDate::todayImmutable();
        $made = 0;
        for ($i = 0; $i < self::CATCH_UP; $i++) {
            $result = $this->makeNext($repeatId, $today);
            if ($result === null) {
                break;
            }
            $made += $result ? 1 : 0;
        }

        return $made;
    }

    /** @return bool|null true when an invoice was made, false when a date was skipped (already made), null when nothing is due */
    private function makeNext(string $repeatId, CarbonImmutable $today): ?bool
    {
        /** @var array{repeat: RecurringInvoice, invoice_id: string, outcome: string, note: string|null}|null $after */
        $after = null;
        try {
            $result = DB::transaction(function () use ($repeatId, $today, &$after): ?bool {
                $r = RecurringInvoice::query()->whereKey($repeatId)->lockForUpdate()->first();
                if (! $r instanceof RecurringInvoice || $r->status !== RecurringInvoice::ACTIVE || $r->next_on === null || $r->next_on->gt($today)) {
                    return null;
                }
                $period = $r->next_on->toDateString();
                if (RecurringRun::query()->where('recurring_id', $r->id)->whereDate('period_on', $period)->exists()) {
                    $this->advance($r);

                    return false; // made already (the plan changed to a date that was made): move on
                }
                $invoice = $this->invoices->draftFromSchedule($r, Carbon::parse($today->toDateString(), 'UTC'));
                $outcome = 'draft';
                $note = null;
                if ($r->mode === 'issue') {
                    try {
                        $this->invoices->issue($invoice->id);
                        $outcome = 'issued';
                    } catch (ProblemException $e) {
                        $note = 'Saved as a draft: '.$e->detail;
                    }
                }
                RecurringRun::query()->create(['company_id' => $r->company_id, 'recurring_id' => $r->id, 'period_on' => $period, 'invoice_id' => $invoice->id,
                    'outcome' => $outcome, 'note' => $note]);
                $r->problem = null;
                $r->made_count++;
                $this->advance($r);
                $after = ['repeat' => $r, 'invoice_id' => $invoice->id, 'outcome' => $outcome, 'note' => $note];

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false; // another server made this date at the same moment
        } catch (ProblemException $e) {
            // Usually: the person who set it up can't write invoices any more.
            $this->pauseWith($repeatId, $e->detail);

            return null;
        }
        if ($after !== null) {
            $this->afterMaking($after['repeat'], $after['invoice_id'], $after['outcome'], $after['note']);
        }

        return $result;
    }

    private function advance(RecurringInvoice $r): void
    {
        $r->next_index++;
        $this->repeats->schedule($r);
    }

    private function afterMaking(RecurringInvoice $r, string $invoiceId, string $outcome, ?string $note): void
    {
        $who = (string) ($r->bill_to['name'] ?? 'your client');
        $url = $this->sending->webUrl($r->company_id, '/invoices/'.$invoiceId);
        if ($outcome === 'draft') {
            $this->tell($r, new RepeatInvoiceNews($note === null ? 'draft' : 'left_draft', $who, $url, $note));

            return;
        }
        if (! $r->send_email || $r->email_to === null) {
            return;
        }
        try {
            $invoice = Invoice::query()->findOrFail($invoiceId);
            $this->sending->send($invoice, 'email', $r->email_to, null);
        } catch (\Throwable $e) {
            if (! $e instanceof ProblemException) {
                report($e);
            }
            $detail = $e instanceof ProblemException ? $e->detail : 'The email service didn’t take it. Try sending it again.';
            RecurringRun::query()->where('invoice_id', $invoiceId)->update(['note' => mb_substr('Made, but not emailed: '.$detail, 0, 500)]);
            $this->tell($r, new RepeatInvoiceNews('not_sent', $who, $url, $detail));
        }
    }

    private function pauseWith(string $repeatId, string $problem): void
    {
        $r = DB::transaction(function () use ($repeatId, $problem): ?RecurringInvoice {
            $r = RecurringInvoice::query()->whereKey($repeatId)->lockForUpdate()->first();
            if (! $r instanceof RecurringInvoice || $r->status !== RecurringInvoice::ACTIVE) {
                return null;
            }
            $r->status = RecurringInvoice::PAUSED;
            $r->problem = mb_substr($problem, 0, 500);
            $this->repeats->schedule($r);

            return $r;
        });
        if ($r instanceof RecurringInvoice) {
            $this->tell($r, new RepeatInvoiceNews('paused', (string) ($r->bill_to['name'] ?? 'your client'), $this->sending->webUrl($r->company_id, '/invoices?view=repeat'), $problem));
        }
    }

    private function tell(RecurringInvoice $r, RepeatInvoiceNews $news): void
    {
        $this->people->notify([$r->created_by], $news->withBrand($this->organisations->mailBrand($r->company_id)));
    }
}
