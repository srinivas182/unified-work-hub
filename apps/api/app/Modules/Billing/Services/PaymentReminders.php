<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Reminder;
use App\Modules\Billing\Models\ReminderDue;
use App\Modules\Billing\Permissions;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;

/**
 * Polite payment reminders (Sprint 22D): on the days each company chose
 * around the due date (by default 3 days before, on the day, then 7 and 14
 * days after), at 09:00 in South Africa. WhatsApp first when the client has a
 * cell number and WhatsApp is connected, otherwise email. They stop as soon
 * as the invoice is paid or credited.
 */
final readonly class PaymentReminders
{
    public function __construct(
        private BillingSettings $settings,
        private InvoiceSending $sending,
        private WhatsAppActions $whatsapp,
        private BillingAccess $access,
        private AuditTrail $audit,
    ) {}

    /** Sets (or clears) when the invoice's next reminder is due. */
    public function schedule(Invoice $invoice): void
    {
        $next = $this->nextStep($invoice);
        if ($next === null) {
            ReminderDue::query()->whereKey($invoice->id)->delete();

            return;
        }
        ReminderDue::query()->updateOrCreate(['invoice_id' => $invoice->id], ['group_id' => $invoice->group_id, 'remind_at' => $next[1]]);
    }

    /** Sends the reminders that are due in this workspace. Returns how many went. */
    public function run(): int
    {
        $sent = 0;
        $ids = ReminderDue::query()->where('remind_at', '<=', Carbon::now())->pluck('invoice_id')->all();
        foreach (Invoice::query()->whereIn('id', $ids)->get() as $invoice) {
            $step = $this->nextStep($invoice);
            if ($step !== null && $step[1]->lte(Carbon::now()) && $this->deliver($invoice, $step[0], null) !== null) {
                $sent++;
            }
            $this->schedule($invoice);
        }

        return $sent;
    }

    /**
     * "Remind now", from the invoice or the "who owes us" board.
     *
     * @return array{channel: string}
     */
    public function now(Invoice $invoice): array
    {
        $this->access->assert(Permissions::MANAGE, $invoice->company_id, 'You can’t send this company’s reminders.');
        if (Payments::balance($invoice) === 0) {
            throw new ProblemException(409, 'nothing-owed', 'Nothing owed', 'This invoice is fully paid or credited.');
        }
        $channel = $this->deliver($invoice, null, $this->access->userId());

        return $channel !== null ? ['channel' => $channel]
            : throw new ProblemException(422, 'no-contact', 'No way to reach them', 'Add the client’s email or cell number under “Bill to” on the invoice first.');
    }

    /**
     * The next reminder day not yet sent, and when it goes out.
     *
     * @return array{0: int, 1: Carbon}|null
     */
    private function nextStep(Invoice $invoice): ?array
    {
        $settings = $this->settings->for($invoice->company_id);
        if (! ($settings->reminders_on ?? true) || $invoice->due_on === null || Payments::balance($invoice) === 0) {
            return null;
        }
        $done = Reminder::query()->where('invoice_id', $invoice->id)->whereNotNull('step')->pluck('step')->all();
        $issued = $invoice->issued_at ?? Carbon::now();
        foreach ($settings->reminder_days ?? [-3, 0, 7, 14] as $days) {
            if (in_array((int) $days, $done, true)) {
                continue;
            }
            $at = Carbon::parse($invoice->due_on->toDateString().' 09:00', 'Africa/Johannesburg')->addDays((int) $days)->utc();
            if ($at->lt($issued)) {
                continue; // a "before the due date" day that had already passed when it was issued
            }

            return [(int) $days, $at];
        }

        return null;
    }

    /** Sends one reminder; returns the channel used, or null when there's no way to reach the client. */
    private function deliver(Invoice $invoice, ?int $step, ?string $by): ?string
    {
        $phone = $invoice->bill_to['phone'] ?? null;
        $email = $invoice->bill_to['email'] ?? null;
        $owed = Payments::rand(Payments::balance($invoice));
        $client = (string) ($invoice->bill_to['name'] ?? 'there');
        $company = $this->sending->companyName($invoice);
        $due = $invoice->due_on?->format('j F Y') ?? '';
        $today = Quotes::today();
        $when = $invoice->due_on === null ? '' : ($invoice->due_on->gt($today) ? "is due on {$due}" : ($invoice->due_on->eq($today) ? 'is due today' : "was due on {$due}"));
        $sentence = "Just a friendly reminder that invoice {$invoice->number} for {$owed} {$when}.";
        $channel = null;
        if (is_string($phone) && $phone !== '' && $this->whatsapp->available($invoice->company_id)) {
            $url = $this->sending->link($invoice, 'reminder', $phone, $by);
            if ($this->whatsapp->message($invoice->company_id, $phone, "Hi {$client}, {$sentence} You can pay it here: {$url}\n\nIf you’ve already paid, thank you, and please ignore this.\n{$company}",
                (string) config('uwh.billing.whatsapp_reminder_template', 'uwh_payment_reminder'), [$client, (string) $invoice->number, $owed, $when, $url])) {
                $channel = 'whatsapp';
            }
        }
        if ($channel === null && is_string($email) && $email !== '') {
            $url = $this->sending->link($invoice, 'reminder', $email, $by);
            $this->sending->email($invoice, $email, "Reminder: invoice {$invoice->number} from {$company}", [$sentence, 'If you’ve already paid, thank you, and please ignore this.'],
                null, 'View and pay the invoice', $url, false);
            $channel = 'email';
        }
        if ($channel === null) {
            return null;
        }
        Reminder::query()->create(['company_id' => $invoice->company_id, 'invoice_id' => $invoice->id, 'step' => $step, 'channel' => $channel, 'sent_by' => $by, 'sent_at' => Carbon::now()]);
        $this->audit->record('billing.invoice.reminded', 'invoice', $invoice->id, $invoice->company_id, ['after' => ['channel' => $channel, 'step' => $step]]);

        return $channel;
    }
}
