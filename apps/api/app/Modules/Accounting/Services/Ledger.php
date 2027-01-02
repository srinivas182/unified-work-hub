<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Book;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The general ledger (Sprint 32B, ADR-0087): double entry, balanced, only ever
 * added to. A mistake is put right with a reversal that points back at it.
 *
 * @phpstan-type LineInput array{account_id: string, debit_minor?: int, credit_minor?: int, description?: string|null, contact_type?: string|null, contact_id?: string|null, vat_code?: string|null}
 */
final readonly class Ledger
{
    public function __construct(private Books $books, private AuditTrail $audit) {}

    /**
     * Post an entry. With a source (an invoice, a payment) posting is idempotent:
     * the same source and kind returns the entry already there.
     *
     * @param  list<LineInput>  $lines
     * @param  array{type: string, id: string}|null  $source
     */
    public function post(string $companyId, string $date, string $kind, string $memo, array $lines, ?array $source = null, ?string $postedBy = null, ?string $reverses = null): Entry
    {
        $book = $this->books->get($companyId);
        if ($source !== null && $kind !== 'reversal') {
            $existing = Entry::query()->where('company_id', $companyId)->where('kind', $kind)->where('source_type', $source['type'])->where('source_id', $source['id'])->first();
            if ($existing !== null) {
                return $existing;
            }
        }
        $this->assertDate($book, $date, $kind);
        $rows = $this->checkLines($companyId, $lines);
        $total = array_sum(array_column($rows, 'debit_minor'));

        return DB::transaction(function () use ($book, $companyId, $date, $kind, $memo, $rows, $source, $postedBy, $reverses, $total): Entry {
            $next = (int) ((array) DB::selectOne('UPDATE acc_books SET next_entry = next_entry + 1 WHERE id = ? RETURNING next_entry - 1 AS n', [$book->id]))['n'];
            $entry = Entry::query()->create([
                'company_id' => $companyId, 'number' => 'J-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT), 'date' => $date, 'kind' => $kind,
                'source_type' => $source['type'] ?? null, 'source_id' => $source['id'] ?? null, 'memo' => Str::limit($memo, 300, ''),
                'reverses_id' => $reverses, 'total_minor' => $total, 'posted_by' => $postedBy,
            ]);
            Line::query()->insert(array_map(static fn (array $r, int $i): array => [
                ...$r, 'id' => (string) Str::uuid7(), 'group_id' => $entry->group_id, 'company_id' => $companyId,
                'entry_id' => $entry->id, 'date' => $date, 'position' => $i,
            ], $rows, array_keys($rows)));
            if (in_array($kind, Entry::MANUAL_KINDS, true)) {
                $this->audit->record('accounting.journal.posted', 'journal', $entry->id, $companyId, ['after' => ['number' => $entry->number, 'total_minor' => $total, 'kind' => $kind]]);
            }

            return $entry;
        });
    }

    /** Reverse an entry: the same lines, sides swapped, on its date if that month is open, else today. */
    public function reverse(Entry $entry, string $reason, ?string $by, ?string $date = null): Entry
    {
        if ($entry->reversed_by_id !== null) {
            throw new ProblemException(409, 'already-reversed', 'Already reversed', 'This entry has already been reversed.');
        }
        if ($entry->kind === 'reversal') {
            throw new ProblemException(409, 'is-reversal', 'This is a reversal', 'Post the entry again instead of reversing a reversal.');
        }
        $book = $this->books->get($entry->company_id);
        $on = $date ?? (($book->lock_date !== null && $entry->date->lte($book->lock_date)) || $entry->date->lt($book->starts_on->copy()->subDay())
            ? SaDate::todayImmutable()->toDateString() : $entry->date->toDateString());
        $lines = array_values($entry->lines->map(static fn (Line $l): array => [
            'account_id' => $l->account_id, 'debit_minor' => $l->credit_minor, 'credit_minor' => $l->debit_minor,
            'description' => $l->description, 'contact_type' => $l->contact_type, 'contact_id' => $l->contact_id, 'vat_code' => $l->vat_code,
        ])->all());

        return DB::transaction(function () use ($entry, $reason, $by, $on, $lines): Entry {
            $reversal = $this->post($entry->company_id, $on, 'reversal', "Reverses {$entry->number}: {$reason}", $lines,
                $entry->source_type !== null && $entry->source_id !== null ? ['type' => $entry->source_type, 'id' => $entry->source_id] : null, $by, $entry->id);
            $entry->forceFill(['reversed_by_id' => $reversal->id])->save();
            $this->audit->record('accounting.journal.reversed', 'journal', $entry->id, $entry->company_id, ['after' => ['number' => $entry->number, 'by' => $reversal->number, 'reason' => $reason]]);

            return $reversal;
        });
    }

    /**
     * Set the balances brought in when the books started here. Amounts are
     * debit-positive per account; the difference lands in Opening balances.
     * Setting them again reverses the earlier entry and posts the new one.
     *
     * @param  array<string, int>  $amounts
     */
    public function openingBalances(string $companyId, array $amounts, string $by, Accounts $accounts): ?Entry
    {
        $book = $this->books->get($companyId);
        $equity = $accounts->system($companyId, 'opening_balance');
        $lines = [];
        foreach ($amounts as $accountId => $amount) {
            if ($amount === 0 || $accountId === $equity->id) {
                continue;
            }
            $lines[] = ['account_id' => $accountId, 'debit_minor' => max($amount, 0), 'credit_minor' => max(-$amount, 0)];
        }
        $diff = array_sum(array_column($lines, 'debit_minor')) - array_sum(array_column($lines, 'credit_minor'));
        if ($diff !== 0) {
            $lines[] = ['account_id' => $equity->id, 'debit_minor' => max(-$diff, 0), 'credit_minor' => max($diff, 0), 'description' => 'Difference, so the balances add up'];
        }

        return DB::transaction(function () use ($book, $companyId, $lines, $by): ?Entry {
            $current = Entry::query()->where('company_id', $companyId)->where('kind', 'opening')->whereNull('reversed_by_id')->first();
            if ($current !== null) {
                $this->reverse($current, 'opening balances replaced', $by);
            }
            if (count($lines) < 2) {
                return null; // all cleared
            }

            return $this->post($companyId, $book->starts_on->copy()->subDay()->toDateString(), 'opening', 'Opening balances', $lines, null, $by);
        });
    }

    public function hasPostings(string $accountId): bool
    {
        return Line::query()->where('account_id', $accountId)->exists();
    }

    public function hasAnyPostings(string $companyId): bool
    {
        return Line::query()->where('company_id', $companyId)->exists();
    }

    /**
     * Debits and credits per account up to a date (and from a date, for the year's income and costs).
     *
     * @return array<string, array{debit: int, credit: int}>
     */
    public function totals(string $companyId, ?string $from, string $to): array
    {
        $rows = Line::query()->where('company_id', $companyId)->where('date', '<=', $to)
            ->when($from !== null, fn ($q) => $q->where('date', '>=', $from))
            ->groupBy('account_id')->selectRaw('account_id, sum(debit_minor) as d, sum(credit_minor) as c')->get();
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r->getAttribute('account_id')] = ['debit' => (int) $r->getAttribute('d'), 'credit' => (int) $r->getAttribute('c')];
        }

        return $out;
    }

    /**
     * The trial balance at a date. Income and costs count from the start of the
     * financial year; earlier years' profit sits in retained earnings.
     *
     * @return array{as_at: string, year_from: string, rows: list<array{account: Account, debit: int, credit: int}>, debit: int, credit: int}
     */
    public function trialBalance(string $companyId, string $asAt): array
    {
        $book = $this->books->get($companyId);
        [$yearFrom] = Books::yearOf($book, CarbonImmutable::parse($asAt));
        $all = $this->totals($companyId, null, $asAt);
        $before = $this->totals($companyId, null, $yearFrom->subDay()->toDateString());
        $accounts = Account::query()->where('company_id', $companyId)->orderBy('code')->get();
        $priorProfit = 0; // credit-positive
        foreach ($accounts as $a) {
            if (in_array($a->type, ['income', 'expense'], true) && isset($before[$a->id])) {
                $priorProfit += $before[$a->id]['credit'] - $before[$a->id]['debit'];
            }
        }
        $rows = [];
        $sumD = 0;
        $sumC = 0;
        foreach ($accounts as $a) {
            $t = $all[$a->id] ?? ['debit' => 0, 'credit' => 0];
            if (in_array($a->type, ['income', 'expense'], true) && isset($before[$a->id])) {
                $t = ['debit' => $t['debit'] - $before[$a->id]['debit'], 'credit' => $t['credit'] - $before[$a->id]['credit']];
            }
            $net = $t['debit'] - $t['credit'];
            if ($a->system_key === 'retained_earnings') {
                $net -= $priorProfit;
            }
            if ($net === 0) {
                continue;
            }
            $rows[] = ['account' => $a, 'debit' => max($net, 0), 'credit' => max(-$net, 0)];
            $sumD += max($net, 0);
            $sumC += max(-$net, 0);
        }

        return ['as_at' => $asAt, 'year_from' => $yearFrom->toDateString(), 'rows' => $rows, 'debit' => $sumD, 'credit' => $sumC];
    }

    /**
     * One account's lines between two dates, with the balance brought forward and a running balance.
     *
     * @return array{opening: int, closing: int, lines: list<array{entry: Entry, line: Line, balance: int}>}
     */
    public function accountLines(Account $account, string $from, string $to, int $limit = 500): array
    {
        $sign = $account->debitNormal() ? 1 : -1;
        $openingFrom = null;
        if (in_array($account->type, ['income', 'expense'], true)) {
            [$yearFrom] = Books::yearOf($this->books->get($account->company_id), CarbonImmutable::parse($from));
            $openingFrom = $yearFrom->toDateString();
        }
        $open = Line::query()->where('account_id', $account->id)->where('date', '<', $from)
            ->when($openingFrom !== null, fn ($q) => $q->where('date', '>=', $openingFrom))
            ->selectRaw('coalesce(sum(debit_minor),0) as d, coalesce(sum(credit_minor),0) as c')->first();
        $balance = $sign * ((int) $open?->getAttribute('d') - (int) $open?->getAttribute('c'));
        $opening = $balance;
        $lines = Line::query()->where('account_id', $account->id)->whereBetween('date', [$from, $to])->orderBy('date')->orderBy('entry_id')->orderBy('position')->limit($limit)->get();
        $entries = Entry::query()->whereIn('id', $lines->pluck('entry_id')->unique()->values())->get()->keyBy('id');
        $out = [];
        foreach ($lines as $l) {
            $balance += $sign * ($l->debit_minor - $l->credit_minor);
            $entry = $entries[$l->entry_id] ?? null;
            if ($entry !== null) {
                $out[] = ['entry' => $entry, 'line' => $l, 'balance' => $balance];
            }
        }

        return ['opening' => $opening, 'closing' => $balance, 'lines' => $out];
    }

    private function assertDate(Book $book, string $date, string $kind): void
    {
        $day = CarbonImmutable::parse($date);
        $start = CarbonImmutable::parse($book->starts_on->toDateString());
        if ($kind === 'opening' && ! $day->equalTo($start->subDay())) {
            throw new ProblemException(422, 'opening-date', 'Opening balances date', 'Opening balances sit on '.$start->subDay()->format('j M Y').', the day before the books start here.');
        }
        if ($kind !== 'opening' && $kind !== 'reversal' && $day->lt($start)) {
            throw new ProblemException(422, 'before-books', 'Before the books start', 'The books here start on '.$start->format('j M Y').'. Bring in earlier amounts as opening balances.');
        }
        if ($day->gt(SaDate::todayImmutable()->addYear())) {
            throw new ProblemException(422, 'too-far', 'Too far ahead', 'Pick a date within the next year.');
        }
        Books::assertOpen($book, $date);
    }

    /**
     * @param  list<LineInput>  $lines
     * @return list<array{account_id: string, debit_minor: int, credit_minor: int, description: string|null, contact_type: string|null, contact_id: string|null, vat_code: string|null}>
     */
    private function checkLines(string $companyId, array $lines): array
    {
        $rows = [];
        foreach ($lines as $l) {
            $d = (int) ($l['debit_minor'] ?? 0);
            $c = (int) ($l['credit_minor'] ?? 0);
            if ($d === 0 && $c === 0) {
                continue; // empty rows in a form
            }
            if ($d < 0 || $c < 0 || ($d > 0 && $c > 0)) {
                throw new ProblemException(422, 'bad-line', 'One side per line', 'Each line is either a debit or a credit, never both, and never negative.');
            }
            $rows[] = ['account_id' => $l['account_id'], 'debit_minor' => $d, 'credit_minor' => $c, 'description' => isset($l['description']) ? Str::limit((string) $l['description'], 300, '') : null,
                'contact_type' => $l['contact_type'] ?? null, 'contact_id' => $l['contact_id'] ?? null, 'vat_code' => $l['vat_code'] ?? null];
        }
        if (count($rows) < 2) {
            throw new ProblemException(422, 'too-few-lines', 'At least two lines', 'An entry needs at least one debit and one credit.');
        }
        $diff = array_sum(array_column($rows, 'debit_minor')) - array_sum(array_column($rows, 'credit_minor'));
        if ($diff !== 0) {
            throw new ProblemException(422, 'not-balanced', 'It doesn’t balance', 'Debits and credits differ by R '.number_format(abs($diff) / 100, 2, '.', ' ').'. They must be equal.');
        }
        $ids = array_values(array_unique(array_column($rows, 'account_id')));
        $found = Account::query()->where('company_id', $companyId)->whereIn('id', $ids)->get(['id', 'archived_at'])->keyBy('id');
        foreach ($ids as $id) {
            $a = $found[$id] ?? null;
            if ($a === null) {
                throw new ProblemException(422, 'unknown-account', 'Unknown account', 'One of the accounts isn’t in this company’s books.');
            }
            if ($a->archived_at !== null) {
                throw new ProblemException(422, 'archived-account', 'Archived account', 'One of the accounts is archived. Restore it first, or pick another.');
            }
        }

        return $rows;
    }
}
