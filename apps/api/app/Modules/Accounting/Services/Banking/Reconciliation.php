<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Banking;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankLine;
use App\Modules\Accounting\Models\BankReconciliation;
use App\Modules\Accounting\Models\Line;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A month of a bank account, reconciled (Sprint 33C, ADR-0092).
 *
 * The bank's balance at month end should equal the books' balance, less
 * amounts in the books the bank hasn't shown yet ("not on the statement
 * yet"), plus statement lines not matched, plus lines left out. When the
 * difference is nil and nothing is left to match, the month can be signed off.
 *
 * Amounts in the books dated before the first statement line are taken as
 * already on the bank: the first statement's balance carries them.
 *
 * @phpstan-type Month array{month: string, label: string, from: string, to: string, statement_balance_minor: int|null, statement_balance_from: string|null, books_balance_minor: int, unpresented: list<array{entry_id: string, number: string, date: string, memo: string, amount_minor: int}>, unpresented_minor: int, to_match: int, to_match_minor: int, left_out_minor: int, matched: int, auto_matched: int, difference_minor: int|null, reconciled: bool, signed: array{by: string, at: string, statement_balance_minor: int, note: string|null}|null}
 */
final readonly class Reconciliation
{
    public function __construct(private AuditTrail $audit) {}

    /**
     * Months that have statement lines, newest first, with where each stands.
     *
     * @return list<array{month: string, label: string, to_match: int, reconciled: bool, signed: bool}>
     */
    public function months(BankAccount $bankAccount): array
    {
        $first = BankLine::query()->where('bank_account_id', $bankAccount->id)->min('date');
        if ($first === null) {
            return [];
        }
        $last = (string) BankLine::query()->where('bank_account_id', $bankAccount->id)->max('date');
        $signed = BankReconciliation::query()->where('bank_account_id', $bankAccount->id)->pluck('month_end')
            ->map(fn ($d): string => CarbonImmutable::parse((string) $d)->format('Y-m'))->flip()->all();
        $out = [];
        for ($m = CarbonImmutable::parse($last)->startOfMonth(); $m->gte(CarbonImmutable::parse((string) $first)->startOfMonth()); $m = $m->subMonth()) {
            $month = $this->month($bankAccount, $m->format('Y-m'));
            $out[] = ['month' => $month['month'], 'label' => $month['label'], 'to_match' => $month['to_match'], 'reconciled' => $month['reconciled'], 'signed' => isset($signed[$month['month']])];
        }

        return $out;
    }

    /**
     * @return Month
     */
    public function month(BankAccount $bankAccount, string $month, ?int $enteredBalance = null): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month) ?: throw new ProblemException(422, 'bad-month', 'Pick a month', 'Months look like 2026-11.');
        $from = $start->toDateString();
        $to = $start->endOfMonth()->toDateString();
        $firstLine = (string) (BankLine::query()->where('bank_account_id', $bankAccount->id)->min('date') ?? $from);

        $last = BankLine::query()->where('bank_account_id', $bankAccount->id)->where('date', '<=', $to)->whereNotNull('balance_minor')
            ->orderByDesc('date')->orderByDesc('created_at')->orderByDesc('id')->first();
        $statement = $enteredBalance ?? ($last !== null && $last->date->toDateString() >= $from ? $last->balance_minor : null);

        $books = (int) Line::query()->where('account_id', $bankAccount->account_id)->where('date', '<=', $to)->sum(DB::raw('debit_minor - credit_minor'));

        $linked = BankLine::query()->where('bank_account_id', $bankAccount->id)->whereNotNull('entry_id')->pluck('entry_id')->all();
        $unpresented = [];
        $rows = Line::query()->join('acc_entries as e', 'e.id', '=', 'acc_lines.entry_id')
            ->where('acc_lines.account_id', $bankAccount->account_id)->where('acc_lines.date', '<=', $to)->where('acc_lines.date', '>=', $firstLine)
            ->where('e.kind', '!=', 'opening')->whereNull('e.reversed_by_id')->whereNull('e.reverses_id')->whereNotIn('e.id', $linked)
            ->orderBy('acc_lines.date')->get(['acc_lines.entry_id', 'acc_lines.date', 'acc_lines.debit_minor', 'acc_lines.credit_minor', 'e.memo', 'e.number']);
        foreach ($rows as $r) {
            $unpresented[] = ['entry_id' => (string) $r->getAttribute('entry_id'), 'number' => (string) $r->getAttribute('number'),
                'date' => CarbonImmutable::parse((string) $r->getAttribute('date'))->toDateString(), 'memo' => (string) $r->getAttribute('memo'),
                'amount_minor' => (int) $r->getAttribute('debit_minor') - (int) $r->getAttribute('credit_minor')];
        }
        $unpresentedTotal = array_sum(array_column($unpresented, 'amount_minor'));

        $open = BankLine::query()->where('bank_account_id', $bankAccount->id)->where('date', '<=', $to);
        $toMatch = (clone $open)->where('status', 'new')->count();
        $toMatchMinor = (int) (clone $open)->where('status', 'new')->sum('amount_minor');
        $leftOut = (int) (clone $open)->where('status', 'ignored')->sum('amount_minor');
        $inMonth = BankLine::query()->where('bank_account_id', $bankAccount->id)->whereBetween('date', [$from, $to])->where('status', 'matched');
        $matched = (clone $inMonth)->count();
        $auto = (clone $inMonth)->whereNull('matched_by')->count();

        $difference = $statement === null ? null : $statement - ($books - $unpresentedTotal + $toMatchMinor + $leftOut);
        $signed = BankReconciliation::query()->where('bank_account_id', $bankAccount->id)->where('month_end', $to)->first();

        return [
            'month' => $start->format('Y-m'), 'label' => $start->format('F Y'), 'from' => $from, 'to' => $to,
            'statement_balance_minor' => $statement, 'statement_balance_from' => $enteredBalance !== null ? 'entered' : ($statement !== null ? 'statement' : null),
            'books_balance_minor' => $books, 'unpresented' => $unpresented, 'unpresented_minor' => $unpresentedTotal,
            'to_match' => $toMatch, 'to_match_minor' => $toMatchMinor, 'left_out_minor' => $leftOut, 'matched' => $matched, 'auto_matched' => $auto,
            'difference_minor' => $difference, 'reconciled' => $difference === 0 && $toMatch === 0,
            'signed' => $signed === null ? null : ['by' => $signed->signed_by, 'at' => $signed->signed_at->toIso8601String(), 'statement_balance_minor' => $signed->statement_balance_minor, 'note' => $signed->note],
        ];
    }

    /** Sign the month off. Only when nothing is left to match and the difference is nil. */
    public function signOff(BankAccount $bankAccount, string $month, ?int $enteredBalance, ?string $note, string $userId): BankReconciliation
    {
        $m = $this->month($bankAccount, $month, $enteredBalance);
        if ($m['signed'] !== null) {
            throw new ProblemException(409, 'already-signed', 'Already signed off', $m['label'].' is already signed off.');
        }
        if ($m['to_match'] > 0) {
            throw new ProblemException(422, 'lines-to-match', 'Lines still to match', $m['to_match'].' line'.($m['to_match'] === 1 ? ' is' : 's are').' still to match up to the end of '.$m['label'].'.');
        }
        if ($m['difference_minor'] === null) {
            throw new ProblemException(422, 'balance-needed', 'What does the statement say?', 'Type the balance on your bank statement at the end of '.$m['label'].'.');
        }
        if ($m['difference_minor'] !== 0) {
            throw new ProblemException(422, 'not-balanced', 'It doesn’t balance yet', 'The bank and the books are '.self::rand(abs($m['difference_minor'])).' apart at the end of '.$m['label'].'.');
        }
        $rec = BankReconciliation::query()->create([
            'company_id' => $bankAccount->company_id, 'bank_account_id' => $bankAccount->id, 'month_end' => $m['to'],
            'statement_balance_minor' => (int) $m['statement_balance_minor'], 'books_balance_minor' => $m['books_balance_minor'], 'unpresented_minor' => $m['unpresented_minor'],
            'matched' => $m['matched'], 'auto_matched' => $m['auto_matched'], 'signed_by' => $userId, 'signed_at' => Carbon::now(), 'note' => $note,
        ]);
        $this->audit->record('accounting.bank_month.signed_off', 'bank_account', $bankAccount->id,
            changes: ['after' => ['month' => $m['month'], 'statement_balance_minor' => $m['statement_balance_minor']]], companyId: $bankAccount->company_id);

        return $rec;
    }

    /** Take a sign-off back, with a reason the audit log keeps. */
    public function undo(BankAccount $bankAccount, string $month, string $reason): void
    {
        $end = (CarbonImmutable::createFromFormat('!Y-m', $month) ?: throw new ProblemException(422, 'bad-month', 'Pick a month', 'Months look like 2026-11.'))->endOfMonth()->toDateString();
        $rec = BankReconciliation::query()->where('bank_account_id', $bankAccount->id)->where('month_end', $end)->first()
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That month isn’t signed off.');
        $this->audit->record('accounting.bank_month.reopened', 'bank_account', $bankAccount->id, changes: ['before' => ['month' => $month], 'after' => ['reason' => $reason]], companyId: $bankAccount->company_id);
        $rec->delete();
    }

    /** Is the line's month signed off? Matching inside a signed month is refused. */
    public function isSigned(string $bankAccountId, string $date): bool
    {
        return BankReconciliation::query()->where('bank_account_id', $bankAccountId)->where('month_end', CarbonImmutable::parse($date)->endOfMonth()->toDateString())->exists();
    }

    private static function rand(int $minor): string
    {
        return 'R '.number_format($minor / 100, 2, '.', ' ');
    }
}
