<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Billing\Models\RecurringDue;
use App\Modules\Billing\Models\RecurringInvoice;
use App\Modules\Billing\Models\RecurringRun;
use App\Modules\Billing\Permissions;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use App\Support\Money\Vat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Repeat this invoice" (Batch C, ADR-0171): weekly, monthly, every three
 * months or yearly, from a start date, until an end date or a number of
 * invoices, or for ever. Each date either finishes and numbers the invoice
 * (and can email it) or saves a draft for someone to check. The daily run
 * (RecurringRunner) makes them; this class sets them up and changes them.
 *
 * Dates: a monthly repeat on the 31st falls on the last day of shorter months
 * (28 or 29 February, 30 April) and goes back to the 31st when the month has one.
 */
final readonly class RecurringInvoices
{
    /** The most invoices a repeat makes when someone gives a count. */
    public const MAX_COUNT = 600;

    public function __construct(
        private BillingAccess $access,
        private BillingSettings $settings,
        private Invoices $invoices,
        private ClientDirectory $clients,
        private AuditTrail $audit,
    ) {}

    /**
     * A company's repeating invoices, what comes next and what was made lately.
     *
     * @return array{repeats: list<array<string, mixed>>, can_manage: bool}
     */
    public function list(string $companyId): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s invoices.');
        $rows = RecurringInvoice::query()->where('company_id', $companyId)
            ->orderByRaw("case status when 'active' then 0 when 'paused' then 1 else 2 end")->orderBy('next_on')->orderByDesc('created_at')->limit(300)->get();

        return ['repeats' => array_values($rows->map(fn (RecurringInvoice $r): array => $this->present($r))->all()), 'can_manage' => $this->access->can(Permissions::MANAGE, $companyId)];
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        return $this->present($this->find($id));
    }

    /**
     * Sets up a repeat from an invoice: its client, lines and terms are copied now.
     *
     * @param  array{frequency: string, starts_on: string, ends_on?: string|null, max_count?: int|null, day_of_month?: int|null, mode: string, send_email?: bool, email_to?: string|null}  $data
     * @return array<string, mixed>
     */
    public function create(string $invoiceId, array $data): array
    {
        $invoice = $this->invoices->find($invoiceId);
        $this->access->assert(Permissions::MANAGE, $invoice->company_id, 'You can’t change this company’s invoices.');
        if ($invoice->kind !== Invoice::INVOICE || $invoice->is_deposit) {
            throw new ProblemException(409, 'cannot-repeat', 'This can’t repeat', $invoice->is_deposit ? 'A deposit is asked for once. Repeat an ordinary invoice instead.' : 'Only invoices repeat, not credit notes.');
        }
        $lines = array_values(InvoiceLine::query()->where('invoice_id', $invoice->id)->whereNull('deposit_invoice_id')->orderBy('position')->get()
            ->map(static fn (InvoiceLine $l): array => ['kind' => $l->kind, 'description' => $l->description, 'item_id' => $l->item_id, 'quantity_milli' => $l->quantity_milli,
                'unit' => $l->unit, 'unit_price_minor' => $l->unit_price_minor, 'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code === 'none' ? 'standard' : $l->vat_code])->all());
        if (array_filter($lines, static fn (array $l): bool => $l['kind'] === 'item') === []) {
            throw new ProblemException(422, 'not-ready', 'Add a line first', 'Add at least one line to the invoice before making it repeat.');
        }
        $plan = $this->plan($data, $invoice->bill_to['email'] ?? null);
        $due = $invoice->due_on !== null ? max(0, (int) $invoice->issued_on->diffInDays($invoice->due_on)) : ($this->settings->for($invoice->company_id)->invoice_due_days ?? 30);

        $repeat = DB::transaction(function () use ($invoice, $lines, $plan, $due): RecurringInvoice {
            // Two presses at once: lock the invoice, then check it doesn't already repeat.
            Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();
            if (RecurringInvoice::query()->where('source_invoice_id', $invoice->id)->whereIn('status', [RecurringInvoice::ACTIVE, RecurringInvoice::PAUSED])->exists()) {
                throw new ProblemException(409, 'already-repeats', 'It already repeats', 'This invoice already repeats. Change or stop that repeat under Invoices → Repeating.');
            }
            $repeat = RecurringInvoice::query()->create([
                ...$plan, 'company_id' => $invoice->company_id, 'source_invoice_id' => $invoice->id, 'client_id' => $invoice->client_id, 'bill_to' => $invoice->bill_to,
                'title' => $invoice->title, 'prices_include_vat' => $invoice->prices_include_vat, 'notes' => $invoice->notes, 'terms' => $invoice->terms,
                'lines' => $lines, 'due_days' => min($due, 365), 'status' => RecurringInvoice::ACTIVE, 'made_count' => 0, 'lock_version' => 1,
                'created_by' => $this->access->userId(), 'updated_by' => $this->access->userId(),
            ]);
            $this->schedule($repeat);
            $this->audit->record('billing.repeat.created', 'recurring_invoice', $repeat->id, $repeat->company_id,
                ['after' => ['from' => $invoice->number, 'frequency' => $repeat->frequency, 'starts_on' => $repeat->starts_on->toDateString(), 'mode' => $repeat->mode]]);

            return $repeat;
        });

        return $this->present($repeat);
    }

    /**
     * Changes how often, the dates, or what happens to each invoice. The next date is worked out again from today.
     *
     * @param  array{frequency: string, starts_on: string, ends_on?: string|null, max_count?: int|null, day_of_month?: int|null, mode: string, send_email?: bool, email_to?: string|null, lock_version?: int|null}  $data
     * @return array<string, mixed>
     */
    public function update(string $id, array $data): array
    {
        $repeat = $this->find($id);
        $this->access->assert(Permissions::MANAGE, $repeat->company_id, 'You can’t change this company’s invoices.');
        $plan = $this->plan($data, $repeat->bill_to['email'] ?? null, $repeat->starts_on->toDateString());
        $repeat = DB::transaction(function () use ($repeat, $plan, $data): RecurringInvoice {
            $repeat = RecurringInvoice::query()->whereKey($repeat->id)->lockForUpdate()->firstOrFail();
            if (isset($data['lock_version']) && (int) $data['lock_version'] !== $repeat->lock_version) {
                throw new ProblemException(409, 'conflict', 'Changed by someone else', 'Someone else changed this repeat while you were working. Reload to see their changes.');
            }
            self::assertOpen($repeat);
            $repeat->fill([...$plan, 'updated_by' => $this->access->userId(), 'lock_version' => $repeat->lock_version + 1]);
            $repeat->next_index = self::firstIndexFrom($repeat, self::later(SaDate::todayImmutable(), CarbonImmutable::parse($repeat->starts_on->toDateString())));
            $this->schedule($repeat);
            $this->audit->record('billing.repeat.changed', 'recurring_invoice', $repeat->id, $repeat->company_id, ['after' => ['frequency' => $repeat->frequency, 'mode' => $repeat->mode]]);

            return $repeat;
        });

        return $this->present($repeat);
    }

    /** @return array<string, mixed> */
    public function pause(string $id): array
    {
        return $this->change($id, function (RecurringInvoice $r): void {
            if ($r->status !== RecurringInvoice::ACTIVE) {
                throw new ProblemException(409, 'not-active', 'Not running', 'This repeat isn’t running, so there’s nothing to pause.');
            }
            $r->status = RecurringInvoice::PAUSED;
            $this->schedule($r);
            $this->audit->record('billing.repeat.paused', 'recurring_invoice', $r->id, $r->company_id, ['after' => ['status' => $r->status]]);
        });
    }

    /**
     * Carries on from the next date from today; dates missed while paused are skipped, not made late.
     *
     * @return array<string, mixed>
     */
    public function resume(string $id): array
    {
        return $this->change($id, function (RecurringInvoice $r): void {
            if ($r->status !== RecurringInvoice::PAUSED) {
                throw new ProblemException(409, 'not-paused', 'Not paused', $r->status === RecurringInvoice::ACTIVE ? 'This repeat is already running.' : 'This repeat has ended. Set up a new one from the invoice.');
            }
            $r->status = RecurringInvoice::ACTIVE;
            $r->problem = null;
            $r->next_index = max($r->next_index, self::firstIndexFrom($r, SaDate::todayImmutable()));
            $this->schedule($r);
            $this->audit->record('billing.repeat.resumed', 'recurring_invoice', $r->id, $r->company_id, ['after' => ['status' => $r->status, 'next_on' => $r->next_on?->toDateString()]]);
        });
    }

    /**
     * Stops for good. Invoices already made stay as they are.
     *
     * @return array<string, mixed>
     */
    public function stop(string $id): array
    {
        return $this->change($id, function (RecurringInvoice $r): void {
            self::assertOpen($r);
            $r->status = RecurringInvoice::STOPPED;
            $this->schedule($r);
            $this->audit->record('billing.repeat.stopped', 'recurring_invoice', $r->id, $r->company_id, ['after' => ['status' => $r->status]]);
        });
    }

    public function find(string $id): RecurringInvoice
    {
        $repeat = RecurringInvoice::query()->whereIn('company_id', $this->access->companies(Permissions::VIEW))->find($id);

        return $repeat instanceof RecurringInvoice ? $repeat : throw new ProblemException(404, 'not-found', 'Not found', 'That repeating invoice doesn’t exist.');
    }

    /**
     * The date of the repeat's n-th invoice (0 = the first). Months keep the chosen day,
     * or the month's last day when it's shorter.
     */
    public static function occurrence(RecurringInvoice $r, int $index): CarbonImmutable
    {
        $start = CarbonImmutable::parse($r->starts_on->toDateString(), 'UTC');
        if ($r->frequency === 'weekly') {
            return $start->addDays(7 * $index);
        }
        $step = match ($r->frequency) {
            'quarterly' => 3,
            'yearly' => 12,
            default => 1,
        };
        $day = $r->day_of_month ?? $start->day;
        $month = $start->startOfMonth();
        // The chosen day in the start month is before the start: the first one is a step later.
        $offset = $month->day(min($day, $month->daysInMonth))->lt($start) ? 1 : 0;
        $target = $month->addMonthsNoOverflow($offset + $step * $index);

        return $target->day(min($day, $target->daysInMonth));
    }

    /** The index of the first date on or after $from. */
    public static function firstIndexFrom(RecurringInvoice $r, CarbonImmutable $from): int
    {
        $i = 0;
        while (self::occurrence($r, $i)->lt($from) && $i < 100000) {
            $i++;
        }

        return $i;
    }

    /**
     * Works out the next date from next_index, marks the repeat finished once past its end or count,
     * and keeps the scheduler's row in step. Call with the row locked (or new); saves it.
     */
    public function schedule(RecurringInvoice $r): void
    {
        $next = self::occurrence($r, $r->next_index);
        $over = ($r->ends_on !== null && $next->gt(CarbonImmutable::parse($r->ends_on->toDateString(), 'UTC')))
            || ($r->max_count !== null && $r->made_count >= $r->max_count);
        if ($over && in_array($r->status, [RecurringInvoice::ACTIVE, RecurringInvoice::PAUSED], true)) {
            $r->status = RecurringInvoice::FINISHED;
        }
        $ended = $r->status === RecurringInvoice::FINISHED || $r->status === RecurringInvoice::STOPPED;
        $r->next_on = $ended ? null : Carbon::parse($next->toDateString(), 'UTC');
        $r->save();
        if ($r->status === RecurringInvoice::ACTIVE && ! $ended) {
            RecurringDue::query()->updateOrCreate(['recurring_id' => $r->id], ['group_id' => $r->group_id, 'next_on' => $next->toDateString()]);
        } else {
            RecurringDue::query()->whereKey($r->id)->delete();
        }
    }

    /**
     * Checks and fills in how the repeat runs.
     *
     * @param  array{frequency: string, starts_on: string, ends_on?: string|null, max_count?: int|null, day_of_month?: int|null, mode: string, send_email?: bool, email_to?: string|null}  $data
     * @return array{frequency: string, starts_on: string, ends_on: string|null, max_count: int|null, day_of_month: int|null, mode: string, send_email: bool, email_to: string|null, next_index: int}
     */
    private function plan(array $data, ?string $defaultEmail, ?string $keepStart = null): array
    {
        $today = SaDate::todayImmutable();
        $starts = CarbonImmutable::parse($data['starts_on'], 'UTC');
        // A new repeat can't start in the past; a running one keeps its start.
        if ($starts->lt($today) && $data['starts_on'] !== $keepStart) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a first date from today onwards.');
        }
        $ends = isset($data['ends_on']) ? CarbonImmutable::parse($data['ends_on'], 'UTC') : null;
        if ($ends !== null && $ends->lt($starts)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'The last date can’t be before the first date.');
        }
        $weekly = $data['frequency'] === 'weekly';
        $sendEmail = (bool) ($data['send_email'] ?? false) && $data['mode'] === 'issue';
        $email = isset($data['email_to']) && trim($data['email_to']) !== '' ? trim($data['email_to']) : $defaultEmail;
        if ($sendEmail && ($email === null || $email === '')) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add the email address to send each invoice to, or turn off emailing.');
        }
        $plan = ['frequency' => $data['frequency'], 'starts_on' => $starts->toDateString(), 'ends_on' => $ends?->toDateString(),
            'max_count' => isset($data['max_count']) ? min((int) $data['max_count'], self::MAX_COUNT) : null,
            'day_of_month' => $weekly ? null : ($data['day_of_month'] ?? $starts->day), 'mode' => $data['mode'], 'send_email' => $sendEmail,
            'email_to' => $sendEmail ? $email : null, 'next_index' => 0];
        $probe = new RecurringInvoice($plan);
        if ($ends !== null && self::occurrence($probe, 0)->gt($ends)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'The last date is before the first invoice would be made ('.self::occurrence($probe, 0)->format('j F Y').'). Choose a later last date.');
        }

        return $plan;
    }

    /**
     * Runs a change on the locked row; $work records its own audit event.
     *
     * @param  callable(RecurringInvoice): void  $work
     * @return array<string, mixed>
     */
    private function change(string $id, callable $work): array
    {
        $repeat = $this->find($id);
        $this->access->assert(Permissions::MANAGE, $repeat->company_id, 'You can’t change this company’s invoices.');
        $repeat = DB::transaction(function () use ($repeat, $work): RecurringInvoice {
            $repeat = RecurringInvoice::query()->whereKey($repeat->id)->lockForUpdate()->firstOrFail();
            $work($repeat);
            $repeat->fill(['updated_by' => $this->access->userId(), 'lock_version' => $repeat->lock_version + 1])->save();

            return $repeat;
        });

        return $this->present($repeat);
    }

    private static function assertOpen(RecurringInvoice $r): void
    {
        if ($r->status === RecurringInvoice::STOPPED || $r->status === RecurringInvoice::FINISHED) {
            throw new ProblemException(409, 'ended', 'This repeat has ended', 'It can’t be changed any more. Set up a new repeat from the invoice.');
        }
    }

    private static function later(CarbonImmutable $a, CarbonImmutable $b): CarbonImmutable
    {
        return $a->gt($b) ? $a : $b;
    }

    /** @return array<string, mixed> */
    private function present(RecurringInvoice $r): array
    {
        $worked = array_map(fn (array $l): array => Vat::line($l, $this->settings->for($r->company_id)->vat_registered === true, $r->prices_include_vat), $r->lines);
        $runs = RecurringRun::query()->where('recurring_id', $r->id)->orderByDesc('period_on')->limit(6)->get();
        $numbers = Invoice::query()->whereIn('id', array_values(array_filter($runs->pluck('invoice_id')->all())))->pluck('number', 'id')->all();
        $source = $r->source_invoice_id !== null ? Invoice::query()->whereKey($r->source_invoice_id)->value('number') : null;

        return [
            'id' => $r->id, 'company_id' => $r->company_id, 'source_invoice_id' => $r->source_invoice_id, 'source_number' => is_string($source) ? $source : null,
            'client_id' => $r->client_id, 'client_name' => $r->client_id !== null ? ($this->clients->names([$r->client_id])[$r->client_id] ?? null) : null,
            'bill_to_name' => $r->bill_to['name'] ?? null, 'title' => $r->title, 'total_minor' => array_sum(array_column($worked, 'total_minor')),
            'frequency' => $r->frequency, 'day_of_month' => $r->day_of_month, 'starts_on' => $r->starts_on->toDateString(), 'ends_on' => $r->ends_on?->toDateString(),
            'max_count' => $r->max_count, 'mode' => $r->mode, 'send_email' => $r->send_email, 'email_to' => $r->email_to, 'due_days' => $r->due_days,
            'status' => $r->status, 'next_on' => $r->next_on?->toDateString(), 'made_count' => $r->made_count, 'problem' => $r->problem,
            'recent' => array_values($runs->map(static fn (RecurringRun $run): array => ['period_on' => $run->period_on->toDateString(), 'invoice_id' => $run->invoice_id,
                'number' => $run->invoice_id !== null ? ($numbers[$run->invoice_id] ?? null) : null, 'outcome' => $run->outcome, 'note' => $run->note])->all()),
            'lock_version' => $r->lock_version,
            'can_manage' => $this->access->can(Permissions::MANAGE, $r->company_id),
        ];
    }
}
