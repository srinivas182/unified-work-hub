<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Permissions;
use App\Modules\Integrations\Contracts\CompanyMail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Mail\DocumentEmail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Client statements (Sprint 34C, ADR-0095): what a client was charged and
 * paid over a period, with a running balance, how late what's left is, and
 * how to pay. Downloaded as a PDF or emailed (one client or everyone who
 * owes), by hand or each month on the day the company chooses.
 *
 * @phpstan-type Statement array{client_id: string, client: string, email: string|null, from: string, to: string, opening_minor: int, closing_minor: int, lines: list<array{date: string, kind: string, number: string, debit_minor: int, credit_minor: int, balance_minor: int}>, ageing: array{current: int, days_1_30: int, days_31_60: int, days_61_90: int, days_90_plus: int}}
 */
final readonly class Statements
{
    public function __construct(
        private BillingAccess $access,
        private BillingSettings $settings,
        private CompanyMail $mail,
        private Organisations $organisations,
        private StatementPdf $pdf,
        private AuditTrail $audit,
    ) {}

    /** @return Statement */
    public function build(string $companyId, string $clientId, string $from, string $to): array
    {
        $docs = Invoice::query()->where('company_id', $companyId)->where('client_id', $clientId)->where('status', Invoice::ISSUED)->whereNotNull('number')
            ->where('issued_on', '<=', $to)->orderBy('issued_on')->orderBy('number')->get(['id', 'number', 'kind', 'issued_on', 'due_on', 'total_minor', 'credited_invoice_id', 'bill_to']);
        if ($docs->isEmpty()) {
            throw new ProblemException(404, 'no-statement', 'Nothing to show', 'This client has no invoices here yet.');
        }
        $invoiceIds = $docs->where('kind', Invoice::INVOICE)->pluck('id')->all();
        $payments = Payment::query()->whereIn('invoice_id', $invoiceIds)->where('received_on', '<=', $to)->orderBy('received_on')->get(['invoice_id', 'amount_minor', 'received_on', 'method']);
        $numbers = $docs->pluck('number', 'id')->all();

        $events = [];
        foreach ($docs as $d) {
            $credit = $d->kind === Invoice::CREDIT_NOTE;
            $events[] = ['date' => $d->issued_on->toDateString(), 'kind' => $credit ? 'Credit note' : 'Invoice', 'number' => (string) $d->number,
                'debit_minor' => $credit ? 0 : $d->total_minor, 'credit_minor' => $credit ? $d->total_minor : 0];
        }
        foreach ($payments as $p) {
            $events[] = ['date' => $p->received_on->toDateString(), 'kind' => 'Payment', 'number' => 'for '.($numbers[$p->invoice_id] ?? ''), 'debit_minor' => 0, 'credit_minor' => $p->amount_minor];
        }
        usort($events, static fn (array $a, array $b): int => [$a['date'], $a['credit_minor'] > 0] <=> [$b['date'], $b['credit_minor'] > 0]);
        $opening = 0;
        $lines = [];
        $balance = 0;
        foreach ($events as $e) {
            if ($e['date'] < $from) {
                $opening += $e['debit_minor'] - $e['credit_minor'];
                $balance = $opening;

                continue;
            }
            $balance += $e['debit_minor'] - $e['credit_minor'];
            $lines[] = [...$e, 'balance_minor' => $balance];
        }
        $balance = $lines === [] ? $opening : $balance;

        // How late what's left is, by due date, as at the statement date.
        $paid = [];
        foreach ($payments as $p) {
            $paid[$p->invoice_id] = ($paid[$p->invoice_id] ?? 0) + $p->amount_minor;
        }
        $credited = [];
        foreach ($docs as $d) {
            if ($d->kind === Invoice::CREDIT_NOTE && $d->credited_invoice_id !== null) {
                $credited[$d->credited_invoice_id] = ($credited[$d->credited_invoice_id] ?? 0) + $d->total_minor;
            }
        }
        $ageing = ['current' => 0, 'days_1_30' => 0, 'days_31_60' => 0, 'days_61_90' => 0, 'days_90_plus' => 0];
        $asAt = CarbonImmutable::parse($to);
        foreach ($docs as $d) {
            $owed = $d->kind === Invoice::CREDIT_NOTE ? ($d->credited_invoice_id === null ? -$d->total_minor : 0) : $d->total_minor - ($credited[$d->id] ?? 0) - ($paid[$d->id] ?? 0);
            if ($owed === 0) {
                continue;
            }
            $days = (int) CarbonImmutable::parse(($d->due_on ?? $d->issued_on)->toDateString())->diffInDays($asAt, false);
            $ageing[$days <= 0 ? 'current' : ($days <= 30 ? 'days_1_30' : ($days <= 60 ? 'days_31_60' : ($days <= 90 ? 'days_61_90' : 'days_90_plus')))] += $owed;
        }
        $last = $docs->last();
        $bill = is_array($last->bill_to) ? $last->bill_to : [];

        return ['client_id' => $clientId, 'client' => is_string($bill['name'] ?? null) ? $bill['name'] : 'Client', 'email' => is_string($bill['email'] ?? null) && $bill['email'] !== '' ? $bill['email'] : null,
            'from' => $from, 'to' => $to, 'opening_minor' => $opening, 'closing_minor' => $balance, 'lines' => $lines, 'ageing' => $ageing];
    }

    public function pdf(string $companyId, string $clientId, string $from, string $to): string
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s invoices.');
        $s = $this->build($companyId, $clientId, $from, $to);

        return $this->render($companyId, $s);
    }

    /** Email one client their statement. */
    public function send(string $companyId, string $clientId, string $from, string $to, ?string $email, ?string $message): string
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t send statements for this company.');
        $s = $this->build($companyId, $clientId, $from, $to);
        $address = $email ?? $s['email'] ?? throw new ProblemException(422, 'no-email', 'No email address', 'Add the client’s email to send their statement.');
        $this->deliver($companyId, $s, $address, $message);

        return $address;
    }

    /**
     * Email every client who owes something on the date and has an email address.
     *
     * @return array{sent: int, skipped: list<string>}
     */
    public function sendAll(string $companyId, string $to, ?string $userId = null): array
    {
        if ($userId !== null) {
            $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t send statements for this company.');
        }
        $from = CarbonImmutable::parse($to)->subMonthsNoOverflow(2)->startOfMonth()->toDateString();
        $clients = Invoice::query()->where('company_id', $companyId)->where('status', Invoice::ISSUED)->whereNotNull('client_id')->where('issued_on', '<=', $to)
            ->distinct()->pluck('client_id')->map(fn ($id): string => (string) $id)->all();
        $sent = 0;
        $skipped = [];
        foreach ($clients as $clientId) {
            $s = $this->build($companyId, $clientId, $from, $to);
            if ($s['closing_minor'] <= 0) {
                continue;
            }
            if ($s['email'] === null) {
                $skipped[] = $s['client'];

                continue;
            }
            $this->deliver($companyId, $s, $s['email'], null);
            $sent++;
        }
        $this->audit->record('billing.statements.sent', 'company', $companyId, $companyId, ['after' => ['sent' => $sent, 'as_at' => $to, 'skipped' => count($skipped)]]);

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /** The day each month statements go out by themselves (1–28), or null for never. */
    public function setDay(string $companyId, ?int $day): ?int
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t change this company’s billing settings.');
        $settings = $this->settings->for($companyId);
        if (! $settings->exists) {
            throw new ProblemException(409, 'billing-not-set-up', 'Set up billing first', 'Add your company details under Invoices first.');
        }
        $settings->update(['statement_day' => $day]);
        DB::table('billing_statement_due')->where('company_id', $companyId)->delete();
        if ($day !== null) {
            DB::table('billing_statement_due')->insert(['company_id' => $companyId, 'group_id' => $settings->group_id, 'next_run_on' => self::nextRun($day)]);
        }
        $this->audit->record('billing.statements.scheduled', 'company', $companyId, $companyId, ['after' => ['day' => $day]]);

        return $day;
    }

    public static function nextRun(int $day, ?CarbonImmutable $after = null): string
    {
        $today = $after ?? CarbonImmutable::today();
        $candidate = $today->startOfMonth()->setDay($day);

        return ($candidate->gt($today) ? $candidate : $candidate->addMonthNoOverflow()->setDay($day))->toDateString();
    }

    /** @param Statement $s */
    private function deliver(string $companyId, array $s, string $address, ?string $message): void
    {
        $brand = $this->organisations->mailBrand($companyId);
        $settings = $this->settings->for($companyId);
        $company = $settings->legal_name ?? $brand->name;
        $due = $s['closing_minor'];
        $late = $s['ageing']['days_1_30'] + $s['ageing']['days_31_60'] + $s['ageing']['days_61_90'] + $s['ageing']['days_90_plus'];
        $lines = ['Here is your statement from '.$company.' up to '.CarbonImmutable::parse($s['to'])->format('j F Y').'.',
            $due > 0 ? 'The balance is '.Payments::rand($due).($late > 0 ? ', of which '.Payments::rand($late).' is past due.' : '.') : 'Your account is fully paid. Thank you.'];
        if ($due > 0 && $settings->bank_details !== null) {
            $lines[] = 'You can pay by EFT; our bank details are on the statement.';
        }
        $this->mail->mailer($companyId)->to($address)->send(new DocumentEmail('statement', 'Your statement from '.$company, $company, 'as at '.CarbonImmutable::parse($s['to'])->format('j M Y'),
            $s['client'], $lines, $message, null, null, $brand->toView()['color'], $this->render($companyId, $s), $this->mail->from($companyId)));
        $this->audit->record('billing.statement.sent', 'client', $s['client_id'], $companyId, ['after' => ['to' => $address, 'as_at' => $s['to'], 'balance_minor' => $due]]);
    }

    /** @param Statement $s */
    private function render(string $companyId, array $s): string
    {
        $brand = $this->organisations->mailBrand($companyId);

        return $this->pdf->render($s, $this->settings->for($companyId), ['name' => $brand->name, 'color' => $brand->toView()['color']], Carbon::now());
    }
}
