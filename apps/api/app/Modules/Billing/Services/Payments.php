<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Events\PaymentReceived;
use App\Modules\Billing\Events\PaymentRemoved;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAttempt;
use App\Modules\Billing\Models\ReminderDue;
use App\Modules\Billing\Notifications\InvoicePaid;
use App\Modules\Billing\Notifications\PaymentNeedsCheck;
use App\Modules\Billing\Permissions;
use App\Modules\Identity\Contracts\People;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Money received against invoices (Sprint 22D, ADR-0049): online payments
 * confirmed by the provider, and payments recorded by hand (EFT, cash, card).
 * What's owed = total − issued credit notes − payments; never paid past zero.
 */
final readonly class Payments
{
    public const METHODS = ['eft', 'cash', 'card', 'other'];

    public function __construct(
        private BillingAccess $access,
        private AuditTrail $audit,
        private People $people,
        private Organisations $organisations,
        private TenantContextManager $tenancy,
        private PaymentReminders $reminders,
    ) {}

    /** What is still owed on an issued invoice. */
    public static function balance(Invoice $invoice): int
    {
        if ($invoice->kind !== Invoice::INVOICE || $invoice->status !== Invoice::ISSUED) {
            return 0;
        }
        $credited = (int) Invoice::query()->where('credited_invoice_id', $invoice->id)->where('status', Invoice::ISSUED)->sum('total_minor');
        $paid = (int) Payment::query()->where('invoice_id', $invoice->id)->sum('amount_minor');

        return max(0, $invoice->total_minor - $credited - $paid);
    }

    /**
     * How much more than owed has been paid (two payments for one invoice, say):
     * the company refunds it or keeps it as credit (R1).
     */
    public static function overpaid(Invoice $invoice): int
    {
        if ($invoice->kind !== Invoice::INVOICE || $invoice->status !== Invoice::ISSUED) {
            return 0;
        }
        $credited = (int) Invoice::query()->where('credited_invoice_id', $invoice->id)->where('status', Invoice::ISSUED)->sum('total_minor');
        $paid = (int) Payment::query()->where('invoice_id', $invoice->id)->sum('amount_minor');

        return max(0, $paid - ($invoice->total_minor - $credited));
    }

    /**
     * Records money received by hand.
     *
     * @return array<string, mixed>
     */
    public function record(Invoice $invoice, int $amountMinor, string $method, string $receivedOn, ?string $reference, ?string $note): array
    {
        $this->access->assert(Permissions::MANAGE, $invoice->company_id, 'You can’t record payments for this company.');
        // Two people (or two presses) at once: lock the invoice and work out what's owed again.
        $payment = DB::transaction(function () use ($invoice, $amountMinor, $method, $receivedOn, $reference, $note): Payment {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->status !== Invoice::ISSUED || $invoice->kind !== Invoice::INVOICE) {
                throw new ProblemException(409, 'not-issued', 'Not an issued invoice', 'Payments are recorded against issued invoices.');
            }
            $this->assertNotRepeated($invoice, $amountMinor, $method, $receivedOn, $reference);
            $owed = self::balance($invoice);
            if ($amountMinor > $owed) {
                throw new ProblemException(422, 'too-much', 'More than is owed', 'That’s more than what’s owed ('.self::rand($owed).').');
            }

            return $this->store($invoice, $amountMinor, $method, $receivedOn, $reference, $note, null, $this->access->userId());
        });

        return self::present($payment);
    }

    /**
     * The same payment sent twice: the same reference, or the same amount, day
     * and method from the same person in the last two minutes.
     */
    private function assertNotRepeated(Invoice $invoice, int $amountMinor, string $method, string $receivedOn, ?string $reference): void
    {
        $same = Payment::query()->where('invoice_id', $invoice->id)->where('amount_minor', $amountMinor)->whereDate('received_on', $receivedOn);
        $reference = $reference !== null && trim($reference) !== '' ? trim($reference) : null;
        $repeat = $reference !== null
            ? (clone $same)->where('reference', $reference)->exists()
            : (clone $same)->where('method', $method)->where('recorded_by', $this->access->userId())->where('created_at', '>=', Carbon::now()->subMinutes(2))->exists();
        if ($repeat) {
            throw new ProblemException(409, 'payment-already-recorded', 'Already recorded', 'A payment of '.self::rand($amountMinor).($reference !== null ? ' with reference “'.$reference.'”' : '')
                .' on this day is already on this invoice. Check the payments list before adding it again.');
        }
    }

    /**
     * A payment captured in another accounting system (Sprint 36A). System use: no person is signed in.
     * Records at most what is still owed; returns null if nothing is owed.
     */
    public function recordFromSync(Invoice $invoice, int $amountMinor, string $receivedOn, ?string $reference, string $note): ?string
    {
        if ($invoice->status !== Invoice::ISSUED || $invoice->kind !== Invoice::INVOICE) {
            return null;
        }
        $amount = min($amountMinor, self::balance($invoice));
        if ($amount <= 0) {
            return null;
        }

        return DB::transaction(fn (): string => $this->store($invoice, $amount, 'eft', $receivedOn, $reference !== null ? mb_substr($reference, 0, 100) : null, $note, null, null)->id);
    }

    public function remove(string $paymentId): void
    {
        $payment = Payment::query()->whereIn('company_id', $this->access->companies(Permissions::VIEW))->find($paymentId);
        if (! $payment instanceof Payment) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That payment doesn’t exist.');
        }
        $this->access->assert(Permissions::MANAGE, $payment->company_id, 'You can’t change this company’s payments.');
        if ($payment->attempt_id !== null) {
            throw new ProblemException(409, 'online', 'Paid online', 'An online payment can’t be removed here. Refund it with the payment provider and make a credit note.');
        }
        $this->audit->record('billing.payment.removed', 'invoice', $payment->invoice_id, $payment->company_id, ['before' => ['amount_minor' => $payment->amount_minor, 'method' => $payment->method]]);
        $payment->delete();
        $group = (string) $this->tenancy->current()?->groupId;
        DB::afterCommit(fn () => PaymentRemoved::dispatch($group, $payment->company_id, $payment->invoice_id, $payment->id, $payment->amount_minor));
        $invoice = Invoice::query()->find($payment->invoice_id);
        if ($invoice instanceof Invoice) {
            $this->reminders->schedule($invoice);
        }
    }

    /**
     * An online payment the provider confirmed. Only the exact amount we
     * asked for counts; repeats are ignored. Call inside the workspace.
     */
    public function fromProvider(PaymentAttempt $attempt, PaymentResult $result): void
    {
        DB::transaction(function () use ($attempt, $result): void {
            $attempt = PaymentAttempt::query()->lockForUpdate()->find($attempt->id) ?? $attempt;
            if ($attempt->status === 'paid') {
                return;
            }
            if ($result->status === PaymentResult::FAILED) {
                $attempt->forceFill(['status' => 'failed', 'provider_reference' => $result->providerReference])->save();

                return;
            }
            if ($result->status !== PaymentResult::PAID) {
                return;
            }
            $invoice = Invoice::query()->findOrFail($attempt->invoice_id);
            if ($result->amountMinor !== $attempt->amount_minor) {
                // Never recorded by itself, never silently dropped: finance checks it with the provider (R1).
                if ($attempt->status !== 'mismatch') {
                    $attempt->forceFill(['status' => 'mismatch'])->save(); // keep the reference the provider is asked with
                    $this->audit->record('billing.payment.mismatch', 'invoice', $invoice->id, $invoice->company_id, ['after' => ['asked' => $attempt->amount_minor, 'provider' => $result->amountMinor]]);
                    if ($invoice->created_by !== null) {
                        $this->people->notify([$invoice->created_by], (new PaymentNeedsCheck((string) $invoice->number, self::rand($attempt->amount_minor), self::rand($result->amountMinor),
                            $attempt->provider, (string) $result->providerReference, $this->invoiceUrl($invoice)))->withBrand($this->organisations->mailBrand($invoice->company_id)));
                    }
                }

                return;
            }
            $attempt->forceFill(['status' => 'paid', 'provider_reference' => $result->providerReference])->save();
            $this->store($invoice, $attempt->amount_minor, $attempt->provider, Quotes::today()->toDateString(), $result->providerReference, null, $attempt->id, null);
        });
    }

    /** @return list<array<string, mixed>> */
    public static function forInvoice(string $invoiceId): array
    {
        return array_values(Payment::query()->where('invoice_id', $invoiceId)->orderBy('received_on')->orderBy('created_at')->get()->map(fn (Payment $p): array => self::present($p))->all());
    }

    private function store(Invoice $invoice, int $amount, string $method, string $receivedOn, ?string $reference, ?string $note, ?string $attemptId, ?string $by): Payment
    {
        $payment = Payment::query()->create(['company_id' => $invoice->company_id, 'invoice_id' => $invoice->id, 'amount_minor' => $amount, 'method' => $method,
            'reference' => $reference, 'received_on' => $receivedOn, 'attempt_id' => $attemptId, 'recorded_by' => $by, 'note' => $note]);
        $left = self::balance($invoice);
        if ($left === 0) {
            ReminderDue::query()->whereKey($invoice->id)->delete();
        }
        $this->audit->record('billing.payment.recorded', 'invoice', $invoice->id, $invoice->company_id, ['after' => ['amount_minor' => $amount, 'method' => $method]]);
        $group = (string) $this->tenancy->current()?->groupId;
        DB::afterCommit(fn () => PaymentReceived::dispatch($group, $invoice->company_id, $invoice->id, $payment->id, $amount, $method, $receivedOn, $left === 0));
        if ($attemptId !== null && $invoice->created_by !== null) {
            $url = $this->invoiceUrl($invoice);
            $over = self::overpaid($invoice);
            $this->people->notify([$invoice->created_by], (new InvoicePaid((string) $invoice->number, self::rand($amount), $left === 0, $url, $over > 0 ? self::rand($over) : null))
                ->withBrand($this->organisations->mailBrand($invoice->company_id)));
        }

        return $payment;
    }

    private function invoiceUrl(Invoice $invoice): string
    {
        $host = $this->organisations->companyHost($invoice->company_id) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/invoices/'.$invoice->id;
    }

    /** @return array<string, mixed> */
    private static function present(Payment $p): array
    {
        return ['id' => $p->id, 'amount_minor' => $p->amount_minor, 'method' => $p->method, 'reference' => $p->reference,
            'received_on' => $p->received_on->toDateString(), 'online' => $p->attempt_id !== null, 'note' => $p->note];
    }

    public static function rand(int $minor): string
    {
        return 'R '.number_format($minor / 100, 2, '.', ' ');
    }
}
