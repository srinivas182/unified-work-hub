<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Banking;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankLine;
use App\Modules\Accounting\Models\BankRule;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Accounting\Services\Books;
use App\Modules\Accounting\Services\Ledger;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Purchasing\Contracts\PurchaseDocuments;
use App\Modules\Purchasing\Contracts\SupplierPayments;
use App\Support\Http\ProblemException;
use App\Support\Money\Vat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Matching bank lines to the books (Sprint 33B, ADR-0091).
 *
 * For each line it finds what it could be:
 * - an amount already in the books on this bank account (a payment someone
 *   recorded, a journal);
 * - a client invoice still owed (money in): matching records the payment in
 *   Billing and posts it to this bank;
 * - a supplier invoice still unpaid (money out): matching posts the payment;
 * - money moving between two of the company's own bank accounts;
 * - a rule ("SERVICE FEE → Bank charges").
 *
 * A suggestion is "sure" when it can't reasonably be anything else: the
 * document number is in the line, a rule fits, or exactly one amount already
 * in the books sits within three days. Only amounts already in the books and
 * rules set to match by themselves are matched without a person; anything
 * that records a payment against a client's invoice waits for a click
 * ("Match the 7 sure ones").
 *
 * @phpstan-type Suggestion array{type: string, ref: string, label: string, detail: string, amount_minor: int, sure: bool, score: int, account_id?: string|null, link?: string|null}
 */
final readonly class Matcher
{
    private const WINDOW_DAYS = 10;

    private const SURE_DAYS = 3;

    public function __construct(
        private Ledger $ledger,
        private Accounts $accounts,
        private Books $books,
        private SalesDocuments $sales,
        private PurchaseDocuments $purchases,
        private AuditTrail $audit,
        private Reconciliation $reconciliation,
        private SupplierPayments $supplierPayments,
    ) {}

    /**
     * Suggestions for several lines of one bank account, best first.
     *
     * @param  list<BankLine>  $lines
     * @return array<string, list<Suggestion>> keyed by line id
     */
    public function suggest(BankAccount $bankAccount, array $lines): array
    {
        $open = array_values(array_filter($lines, static fn (BankLine $l): bool => $l->status === 'new'));
        if ($open === []) {
            return [];
        }
        $context = $this->context($bankAccount, $open);
        $out = [];
        foreach ($open as $line) {
            $out[$line->id] = $this->rank($line, $context);
        }

        return $out;
    }

    /** @return list<Suggestion> */
    public function suggestOne(BankLine $line): array
    {
        $bankAccount = BankAccount::query()->findOrFail($line->bank_account_id);

        return $this->suggest($bankAccount, [$line])[$line->id] ?? [];
    }

    /**
     * Match a line.
     *
     * @param  array{type: string, ref?: string|null, account_id?: string|null, vat?: bool, memo?: string|null, rule?: array{contains: string, name?: string|null}|null}  $how
     */
    public function match(BankLine $line, array $how, ?string $userId): BankLine
    {
        if ($line->status !== 'new') {
            throw new ProblemException(409, 'line-not-open', 'Already sorted', $line->status === 'matched' ? 'This line is already matched. Undo it first.' : 'This line is left out. Put it back first.');
        }
        $bankAccount = BankAccount::query()->findOrFail($line->bank_account_id);
        $date = $line->date->toDateString();
        $this->assertOpenMonth($line);

        return DB::transaction(function () use ($line, $how, $userId, $bankAccount, $date): BankLine {
            $locked = BankLine::query()->lockForUpdate()->findOrFail($line->id);
            if ($locked->status !== 'new') {
                throw new ProblemException(409, 'line-not-open', 'Already sorted', 'Someone matched this line a moment ago.');
            }
            [$entryId, $type, $ref, $other] = match ($how['type']) {
                'existing' => [$this->existing($bankAccount, $locked, (string) ($how['ref'] ?? '')), 'existing', null, null],
                'invoice' => $this->invoice($bankAccount, $locked, (string) ($how['ref'] ?? ''), $date),
                'supplier_invoice' => $this->supplierInvoice($bankAccount, $locked, (string) ($how['ref'] ?? ''), $date, $userId),
                'account' => $this->toAccount($bankAccount, $locked, (string) ($how['account_id'] ?? ''), (bool) ($how['vat'] ?? false), $how['memo'] ?? null, $userId, $how['rule'] ?? null),
                'rule' => $this->byRule($bankAccount, $locked, (string) ($how['ref'] ?? ''), $userId),
                'transfer' => $this->transfer($bankAccount, $locked, (string) ($how['ref'] ?? ''), $userId),
                default => throw new ProblemException(422, 'unknown-match', 'Pick what it is', 'Choose one of the suggestions or put it to an account.'),
            };
            $locked->update(['status' => 'matched', 'entry_id' => $entryId, 'match_type' => $type, 'match_ref' => $ref, 'transfer_line_id' => $other,
                'matched_by' => $userId, 'matched_at' => Carbon::now(), 'note' => null]);
            if ($other !== null) {
                BankLine::query()->whereKey($other)->update(['status' => 'matched', 'entry_id' => $entryId, 'match_type' => 'transfer', 'transfer_line_id' => $locked->id,
                    'matched_by' => $userId, 'matched_at' => Carbon::now()]);
            }
            $this->audit->record('accounting.bank_line.matched', 'bank_line', $locked->id, changes: ['after' => ['type' => $type, 'entry' => $entryId, 'auto' => $userId === null]], companyId: $locked->company_id);

            return $locked;
        });
    }

    /** Undo a match: amounts the match put in the books come out again; an amount that was already there stays. */
    public function unmatch(BankLine $line, ?string $userId): BankLine
    {
        if ($line->status !== 'matched') {
            return $line;
        }
        $this->assertOpenMonth($line);

        return DB::transaction(function () use ($line, $userId): BankLine {
            $entry = $line->entry_id !== null ? Entry::query()->find($line->entry_id) : null;
            if ($entry !== null && $line->match_type !== 'existing' && $entry->reversed_by_id === null) {
                $this->ledger->reverse($entry, 'the bank match was undone', $userId);
            }
            if ($line->match_type === 'invoice' && $line->match_ref !== null) {
                $this->sales->removePayment($line->match_ref);
            }
            if ($line->match_type === 'supplier_invoice') {
                $this->supplierPayments->bankMatchUndone($line->id); // Sprint R3: the invoice is owed again in Purchasing
            }
            $clear = ['status' => 'new', 'entry_id' => null, 'match_type' => null, 'match_ref' => null, 'transfer_line_id' => null, 'matched_by' => null, 'matched_at' => null];
            if ($line->transfer_line_id !== null) {
                BankLine::query()->whereKey($line->transfer_line_id)->update($clear);
            }
            $line->update($clear);
            $this->audit->record('accounting.bank_line.unmatched', 'bank_line', $line->id, companyId: $line->company_id);

            return $line;
        });
    }

    /**
     * Match what can be matched without a person (amounts already in the books, rules set to match by themselves).
     *
     * @param  list<BankLine>  $lines
     */
    public function autoMatch(BankAccount $bankAccount, array $lines): int
    {
        return $this->matchSure($bankAccount, $lines, null, ['existing', 'rule']);
    }

    /**
     * Match every line whose best suggestion is sure; a person asked for it.
     *
     * @param  list<BankLine>  $lines
     * @param  list<string>  $types
     */
    public function matchSure(BankAccount $bankAccount, array $lines, ?string $userId, array $types = ['existing', 'rule', 'invoice', 'supplier_invoice', 'transfer']): int
    {
        $matched = 0;
        $taken = [];
        foreach ($this->suggest($bankAccount, $lines) as $lineId => $suggestions) {
            $best = $suggestions[0] ?? null;
            if ($best === null || ! $best['sure'] || ! in_array($best['type'], $types, true) || isset($taken[$best['type'].$best['ref']])) {
                continue;
            }
            if ($best['type'] === 'rule' && $userId === null && ! BankRule::query()->whereKey($best['ref'])->where('auto', true)->exists()) {
                continue;
            }
            $line = BankLine::query()->find($lineId);
            if ($line === null || $line->status !== 'new') {
                continue;
            }
            try {
                $this->match($line, ['type' => $best['type'], 'ref' => $best['ref']], $userId);
                $taken[$best['type'].$best['ref']] = true;
                $matched++;
            } catch (ProblemException) {
                // Something changed since the suggestion (a closed month, a payment recorded elsewhere): leave it for a person.
            }
        }

        return $matched;
    }

    /**
     * What every line of this account is compared with, loaded once.
     *
     * @param  non-empty-list<BankLine>  $lines
     * @return array{book_start: string, bank_account_id: string, existing: list<array{entry_id: string, date: string, amount: int, memo: string, number: string}>, invoices: list<array{id: string, number: string, client: string|null, issued_on: string, owed_minor: int}>, supplier: list<array{id: string, supplier: string|null, invoice_number: string|null, invoice_date: string, owed_minor: int}>, transfers: list<array{id: string, bank_account_id: string, name: string, date: string, amount: int, description: string}>, rules: list<BankRule>, accounts: array<string, string>}
     */
    private function context(BankAccount $bankAccount, array $lines): array
    {
        $dates = array_map(static fn (BankLine $l): string => $l->date->toDateString(), $lines);
        $from = CarbonImmutable::parse(min($dates))->subDays(self::WINDOW_DAYS)->toDateString();
        $to = CarbonImmutable::parse(max($dates))->addDays(self::WINDOW_DAYS)->toDateString();
        $book = $this->books->get($bankAccount->company_id);
        $linked = BankLine::query()->where('company_id', $bankAccount->company_id)->whereNotNull('entry_id')->pluck('entry_id')->all();

        $existing = [];
        $rows = Line::query()->join('acc_entries as e', 'e.id', '=', 'acc_lines.entry_id')
            ->where('acc_lines.account_id', $bankAccount->account_id)->whereBetween('acc_lines.date', [$from, $to])
            ->whereNull('e.reversed_by_id')->whereNull('e.reverses_id')->whereNotIn('e.id', $linked)
            ->get(['acc_lines.entry_id', 'acc_lines.date', 'acc_lines.debit_minor', 'acc_lines.credit_minor', 'e.memo', 'e.number']);
        foreach ($rows as $r) {
            $existing[] = ['entry_id' => (string) $r->getAttribute('entry_id'), 'date' => CarbonImmutable::parse((string) $r->getAttribute('date'))->toDateString(),
                'amount' => (int) $r->getAttribute('debit_minor') - (int) $r->getAttribute('credit_minor'), 'memo' => (string) $r->getAttribute('memo'), 'number' => (string) $r->getAttribute('number')];
        }

        $paid = $this->supplierPaid($bankAccount->company_id);
        $supplier = [];
        foreach ($this->purchases->confirmedSince($bankAccount->company_id, $book->starts_on->toDateString()) as $doc) {
            $owed = $doc['total_minor'] - ($paid[$doc['id']] ?? 0);
            if ($owed > 0) {
                $supplier[] = ['id' => $doc['id'], 'supplier' => $doc['supplier'], 'invoice_number' => $doc['invoice_number'], 'invoice_date' => $doc['invoice_date'], 'owed_minor' => $owed];
            }
        }

        $transfers = [];
        $others = BankAccount::query()->where('company_id', $bankAccount->company_id)->where('id', '!=', $bankAccount->id)->pluck('name', 'id')->all();
        if ($others !== []) {
            foreach (BankLine::query()->whereIn('bank_account_id', array_keys($others))->where('status', 'new')->whereBetween('date', [$from, $to])->get() as $o) {
                $transfers[] = ['id' => $o->id, 'bank_account_id' => $o->bank_account_id, 'name' => (string) $others[$o->bank_account_id], 'date' => $o->date->toDateString(),
                    'amount' => $o->amount_minor, 'description' => $o->description];
            }
        }

        $rules = array_values(BankRule::query()->where('company_id', $bankAccount->company_id)->orderByDesc('times_used')->orderBy('name')->get()->all());
        $accounts = $rules === [] ? [] : Account::query()->whereIn('id', array_map(static fn (BankRule $r): string => $r->account_id, $rules))->get()
            ->mapWithKeys(static fn (Account $a): array => [$a->id => $a->code.' '.$a->name])->all();

        return ['book_start' => $book->starts_on->toDateString(), 'bank_account_id' => $bankAccount->id, 'existing' => $existing,
            'invoices' => $this->sales->openInvoices($bankAccount->company_id), 'supplier' => $supplier, 'transfers' => $transfers, 'rules' => $rules, 'accounts' => $accounts];
    }

    /**
     * @param  array{book_start: string, bank_account_id: string, existing: list<array{entry_id: string, date: string, amount: int, memo: string, number: string}>, invoices: list<array{id: string, number: string, client: string|null, issued_on: string, owed_minor: int}>, supplier: list<array{id: string, supplier: string|null, invoice_number: string|null, invoice_date: string, owed_minor: int}>, transfers: list<array{id: string, bank_account_id: string, name: string, date: string, amount: int, description: string}>, rules: list<BankRule>, accounts: array<string, string>}  $c
     * @return list<Suggestion>
     */
    private function rank(BankLine $line, array $c): array
    {
        $text = $line->description.' '.($line->reference ?? '');
        $norm = self::norm($text);
        $amount = $line->amount_minor;
        $date = CarbonImmutable::parse($line->date->toDateString());
        $out = [];

        $near = array_values(array_filter($c['existing'], static fn (array $e): bool => $e['amount'] === $amount && abs($date->diffInDays(CarbonImmutable::parse($e['date']))) <= self::WINDOW_DAYS));
        $closeCount = count(array_filter($near, static fn (array $e): bool => abs($date->diffInDays(CarbonImmutable::parse($e['date']))) <= self::SURE_DAYS));
        foreach ($near as $e) {
            $days = (int) abs($date->diffInDays(CarbonImmutable::parse($e['date'])));
            $out[] = ['type' => 'existing', 'ref' => $e['entry_id'], 'label' => 'Already in the books: '.$e['memo'], 'detail' => $e['number'].' · '.CarbonImmutable::parse($e['date'])->format('j M Y'),
                'amount_minor' => $e['amount'], 'sure' => $closeCount === 1 && $days <= self::SURE_DAYS, 'score' => 90 - $days * 3];
        }

        if ($amount > 0) {
            foreach ($c['invoices'] as $inv) {
                $numberHit = self::contains($norm, $inv['number']);
                $nameHit = $inv['client'] !== null && self::nameHit($norm, $inv['client']);
                if ($inv['owed_minor'] === $amount || ($numberHit && $amount < $inv['owed_minor'])) {
                    $full = $inv['owed_minor'] === $amount;
                    $out[] = ['type' => 'invoice', 'ref' => $inv['id'], 'label' => ($full ? 'Payment for ' : 'Part payment for ').$inv['number'].($inv['client'] !== null ? ' · '.$inv['client'] : ''),
                        'detail' => 'Owed '.self::rand($inv['owed_minor']).' since '.CarbonImmutable::parse($inv['issued_on'])->format('j M Y'), 'amount_minor' => min($amount, $inv['owed_minor']),
                        'sure' => $numberHit && $full, 'score' => 50 + ($numberHit ? 40 : 0) + ($nameHit ? 15 : 0) + ($full ? 5 : 0), 'link' => '/invoices/'.$inv['id']];
                }
            }
        } else {
            foreach ($c['supplier'] as $doc) {
                $numberHit = $doc['invoice_number'] !== null && self::contains($norm, $doc['invoice_number']);
                $nameHit = $doc['supplier'] !== null && self::nameHit($norm, $doc['supplier']);
                if ($doc['owed_minor'] === -$amount || ($numberHit && -$amount < $doc['owed_minor'])) {
                    $full = $doc['owed_minor'] === -$amount;
                    $out[] = ['type' => 'supplier_invoice', 'ref' => $doc['id'],
                        'label' => ($full ? 'Paying ' : 'Part paying ').($doc['supplier'] ?? 'a supplier').($doc['invoice_number'] !== null ? ' invoice '.$doc['invoice_number'] : ''),
                        'detail' => 'Unpaid '.self::rand($doc['owed_minor']).' from '.CarbonImmutable::parse($doc['invoice_date'])->format('j M Y'), 'amount_minor' => -min(-$amount, $doc['owed_minor']),
                        'sure' => $full && ($numberHit || $nameHit), 'score' => 45 + ($numberHit ? 40 : 0) + ($nameHit ? 20 : 0) + ($full ? 5 : 0), 'link' => '/purchases?invoice='.$doc['id']];
                }
            }
        }

        $pairs = array_values(array_filter($c['transfers'], static fn (array $t): bool => $t['amount'] === -$amount && abs($date->diffInDays(CarbonImmutable::parse($t['date']))) <= self::SURE_DAYS));
        foreach ($pairs as $t) {
            $out[] = ['type' => 'transfer', 'ref' => $t['id'], 'label' => ($amount < 0 ? 'Moved to ' : 'Moved from ').$t['name'],
                'detail' => CarbonImmutable::parse($t['date'])->format('j M Y').' · '.$t['description'], 'amount_minor' => $amount, 'sure' => count($pairs) === 1, 'score' => 85];
        }

        foreach ($c['rules'] as $rule) {
            if ($rule->fits($text, $amount)) {
                $out[] = ['type' => 'rule', 'ref' => $rule->id, 'label' => 'Rule “'.$rule->name.'”: '.($c['accounts'][$rule->account_id] ?? 'an account'),
                    'detail' => 'Lines with “'.$rule->contains.'”'.($rule->vat ? ' · includes VAT' : ''), 'amount_minor' => $amount, 'sure' => true, 'score' => 80, 'account_id' => $rule->account_id];
                break; // the most used rule that fits wins
            }
        }

        usort($out, static fn (array $a, array $b): int => [$b['sure'], $b['score']] <=> [$a['sure'], $a['score']]);
        $sure = array_values(array_filter($out, static fn (array $s): bool => $s['sure']));
        if (count($sure) > 1) { // two different sure answers: not sure after all
            $out = array_map(static fn (array $s): array => [...$s, 'sure' => false], $out);
        }

        return array_slice($out, 0, 6);
    }

    private function existing(BankAccount $bankAccount, BankLine $line, string $entryId): string
    {
        $entry = Entry::query()->find($entryId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That entry isn’t in the books.');
        $amount = (int) Line::query()->where('entry_id', $entry->id)->where('account_id', $bankAccount->account_id)->sum(DB::raw('debit_minor - credit_minor'));
        if ($entry->reversed_by_id !== null || $amount !== $line->amount_minor) {
            throw new ProblemException(422, 'amounts-differ', 'The amounts differ', 'That entry doesn’t move '.self::rand(abs($line->amount_minor)).' through this bank account.');
        }
        if (BankLine::query()->where('entry_id', $entry->id)->exists()) {
            throw new ProblemException(409, 'entry-taken', 'Already matched', 'Another bank line is matched to that entry.');
        }

        return $entry->id;
    }

    /** @return array{0: string, 1: string, 2: string, 3: null} */
    private function invoice(BankAccount $bankAccount, BankLine $line, string $invoiceId, string $date): array
    {
        if ($line->amount_minor <= 0) {
            throw new ProblemException(422, 'money-out', 'This is money out', 'Only money in can pay a client’s invoice.');
        }
        $doc = $this->sales->document($invoiceId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That invoice isn’t issued.');
        if ($doc['company_id'] !== $bankAccount->company_id) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That invoice isn’t here.');
        }
        $paymentId = $this->sales->recordPayment($invoiceId, $line->amount_minor, $date, mb_substr($line->reference ?? $line->description, 0, 100));
        $entry = $this->ledger->post($bankAccount->company_id, $date, 'payment', 'Payment for '.$doc['number'].($doc['client'] !== null ? ' · '.$doc['client'] : '').' · bank',
            [['account_id' => $bankAccount->account_id, 'debit_minor' => $line->amount_minor],
                ['account_id' => $this->accounts->system($bankAccount->company_id, 'debtors')->id, 'credit_minor' => $line->amount_minor, 'contact_type' => 'client', 'contact_id' => $doc['client_id']]],
            ['type' => 'payment', 'id' => $paymentId]);

        return [$entry->id, 'invoice', $paymentId, null];
    }

    /** @return array{0: string, 1: string, 2: string, 3: null} */
    private function supplierInvoice(BankAccount $bankAccount, BankLine $line, string $invoiceId, string $date, ?string $userId): array
    {
        if ($line->amount_minor >= 0) {
            throw new ProblemException(422, 'money-in', 'This is money in', 'Only money out can pay a supplier.');
        }
        $doc = $this->purchases->document($invoiceId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That supplier invoice isn’t confirmed.');
        $owed = $doc['total_minor'] - ($this->supplierPaid($bankAccount->company_id)[$invoiceId] ?? 0);
        if (-$line->amount_minor > $owed) {
            throw new ProblemException(422, 'too-much', 'More than is owed', 'That’s more than what’s still owed ('.self::rand($owed).').');
        }
        // A supplier invoice can be paid in parts; the bank line keeps which invoice it paid. Matched entries carry no source,
        // so undoing and matching again posts afresh (the reversal stays in the books).
        $entry = $this->ledger->post($bankAccount->company_id, $date, 'supplier_payment', 'Paid '.($doc['supplier'] ?? 'supplier').($doc['invoice_number'] !== null ? ' invoice '.$doc['invoice_number'] : ''),
            [['account_id' => $this->accounts->system($bankAccount->company_id, 'creditors')->id, 'debit_minor' => -$line->amount_minor, 'contact_type' => 'supplier', 'contact_id' => $doc['supplier_id']],
                ['account_id' => $bankAccount->account_id, 'credit_minor' => -$line->amount_minor]],
            null, $userId);
        // Sprint R3: the invoice is paid (or part paid) in Purchasing too, and the supplier is told when it's all paid.
        $this->supplierPayments->paidFromBank($invoiceId, -$line->amount_minor, $date, mb_substr($line->reference ?? $line->description, 0, 60), $line->id);

        return [$entry->id, 'supplier_invoice', $invoiceId, null];
    }

    /**
     * Put a line to an account, optionally saving a rule for next time.
     *
     * @param  array{contains: string, name?: string|null}|null  $rule
     * @return array{0: string, 1: string, 2: string|null, 3: null}
     */
    private function toAccount(BankAccount $bankAccount, BankLine $line, string $accountId, bool $vat, ?string $memo, ?string $userId, ?array $rule): array
    {
        $account = $this->accounts->find($accountId);
        if ($account->company_id !== $bankAccount->company_id || $account->archived_at !== null || $account->id === $bankAccount->account_id) {
            throw new ProblemException(422, 'bad-account', 'Pick another account', 'Choose an open account in these books, other than this bank.');
        }
        $ruleId = null;
        if ($rule !== null && trim($rule['contains']) !== '') {
            $saved = BankRule::query()->create(['company_id' => $bankAccount->company_id, 'name' => mb_substr(trim((string) ($rule['name'] ?? '')) ?: trim($rule['contains']), 0, 80),
                'contains' => mb_substr(trim($rule['contains']), 0, 80), 'direction' => $line->amount_minor > 0 ? 'in' : 'out', 'account_id' => $account->id, 'vat' => $vat, 'auto' => true, 'created_by' => $userId]);
            $this->audit->record('accounting.bank_rule.created', 'bank_rule', $saved->id, changes: ['after' => ['contains' => $saved->contains, 'account' => $account->code]], companyId: $bankAccount->company_id);
            $ruleId = $saved->id;
        }
        $entry = $this->postToAccount($bankAccount, $line, $account, $vat, $memo ?? $line->description, $userId);

        return [$entry->id, $ruleId !== null ? 'rule' : 'account', $ruleId, null];
    }

    /** @return array{0: string, 1: string, 2: string, 3: null} */
    private function byRule(BankAccount $bankAccount, BankLine $line, string $ruleId, ?string $userId): array
    {
        $rule = BankRule::query()->find($ruleId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That rule isn’t here any more.');
        if ($rule->company_id !== $bankAccount->company_id) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That rule isn’t here.');
        }
        $entry = $this->postToAccount($bankAccount, $line, $this->accounts->find($rule->account_id), $rule->vat, $line->description, $userId);
        $rule->increment('times_used');

        return [$entry->id, 'rule', $rule->id, null];
    }

    /** @return array{0: string, 1: string, 2: null, 3: string} */
    private function transfer(BankAccount $bankAccount, BankLine $line, string $otherLineId, ?string $userId): array
    {
        $other = BankLine::query()->lockForUpdate()->find($otherLineId) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That bank line isn’t here.');
        $otherAccount = BankAccount::query()->find($other->bank_account_id);
        if ($otherAccount === null || $otherAccount->company_id !== $bankAccount->company_id || $otherAccount->id === $bankAccount->id || $other->status !== 'new' || $other->amount_minor !== -$line->amount_minor) {
            throw new ProblemException(422, 'not-a-transfer', 'Not the other side', 'Pick the same amount going the other way in another of this company’s bank accounts.');
        }
        [$in, $out] = $line->amount_minor > 0 ? [$bankAccount, $otherAccount] : [$otherAccount, $bankAccount];
        $abs = abs($line->amount_minor);
        $date = max($line->date->toDateString(), $other->date->toDateString());
        $entry = $this->ledger->post($bankAccount->company_id, $date, 'transfer', 'Moved from '.$out->name.' to '.$in->name,
            [['account_id' => $in->account_id, 'debit_minor' => $abs], ['account_id' => $out->account_id, 'credit_minor' => $abs]],
            null, $userId);

        return [$entry->id, 'transfer', null, $other->id];
    }

    private function postToAccount(BankAccount $bankAccount, BankLine $line, Account $account, bool $vat, string $memo, ?string $userId): Entry
    {
        $abs = abs($line->amount_minor);
        $in = $line->amount_minor > 0;
        $lines = [['account_id' => $bankAccount->account_id, ($in ? 'debit_minor' : 'credit_minor') => $abs]];
        if ($vat) {
            $rate = Vat::standardRate();
            $net = intdiv($abs * 10000 + intdiv(10000 + $rate, 2), 10000 + $rate);
            $vatAmount = $abs - $net;
            $lines[] = ['account_id' => $account->id, ($in ? 'credit_minor' : 'debit_minor') => $net];
            $lines[] = ['account_id' => $this->accounts->system($bankAccount->company_id, $in ? 'vat_output' : 'vat_input')->id, ($in ? 'credit_minor' : 'debit_minor') => $vatAmount, 'vat_code' => $in ? 'output' : 'input'];
        } else {
            $lines[] = ['account_id' => $account->id, ($in ? 'credit_minor' : 'debit_minor') => $abs];
        }
        $lines = array_values(array_filter($lines, static fn (array $l): bool => ($l['debit_minor'] ?? 0) + ($l['credit_minor'] ?? 0) > 0));

        return $this->ledger->post($bankAccount->company_id, $line->date->toDateString(), 'bank', mb_substr($memo, 0, 300), $lines, null, $userId);
    }

    /** @return array<string, int> what's been paid on each supplier invoice: through the bank, and marked paid in Purchasing (Sprint R3) */
    private function supplierPaid(string $companyId): array
    {
        /** @var array<string, int> $paid */
        $paid = BankLine::query()->where('company_id', $companyId)->where('match_type', 'supplier_invoice')->where('status', 'matched')
            ->selectRaw('match_ref, -sum(amount_minor) as paid')->groupBy('match_ref')->pluck('paid', 'match_ref')->map(fn ($v): int => (int) $v)->all();
        foreach ($this->supplierPayments->paidOutsideBank($companyId, '9999-12-31') as $invoiceId => $amount) {
            $paid[$invoiceId] = ($paid[$invoiceId] ?? 0) + $amount;
        }

        return $paid;
    }

    private function assertOpenMonth(BankLine $line): void
    {
        if ($this->reconciliation->isSigned($line->bank_account_id, $line->date->toDateString())) {
            throw new ProblemException(409, 'month-signed-off', 'That month is signed off', $line->date->format('F Y').' is reconciled and signed off. An owner can take the sign-off back first.');
        }
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? $s);
    }

    /** Is a document number in the text? "INV-0042" also matches "INV0042" and "INV 0042". */
    private static function contains(string $normText, string $number): bool
    {
        $n = self::norm($number);
        if (trim($n) === '') {
            return false;
        }
        $squashed = str_replace(' ', '', $normText);

        return str_contains(' '.$normText.' ', ' '.trim($n).' ') || (mb_strlen(str_replace(' ', '', $n)) >= 5 && str_contains($squashed, str_replace(' ', '', $n)));
    }

    /** The first meaningful word of a name (4+ letters, not "the", "pty", "ltd") in the text. */
    private static function nameHit(string $normText, string $name): bool
    {
        foreach (explode(' ', self::norm($name)) as $word) {
            if (mb_strlen($word) >= 4 && ! in_array($word, ['the', 'trading', 'holdings', 'services', 'solutions', 'group', 'company'], true)) {
                return str_contains(' '.$normText.' ', ' '.$word.' ');
            }
        }

        return false;
    }

    private static function rand(int $minor): string
    {
        return 'R '.number_format($minor / 100, 2, '.', ' ');
    }
}
