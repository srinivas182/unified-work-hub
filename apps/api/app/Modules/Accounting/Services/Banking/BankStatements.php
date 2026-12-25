<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Banking;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankImport;
use App\Modules\Accounting\Models\BankLine;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bank accounts and their statement lines (Sprint 33A, ADR-0090).
 *
 * Every line gets a fingerprint: the bank's own transaction id when the file
 * has one (OFX), otherwise date + amount + description + how many identical
 * lines came before it in the same file. That last part keeps two real R50
 * fees on one day apart, while the same statement (or an overlapping one)
 * brought in again adds nothing.
 *
 * @phpstan-import-type Mapping from StatementParser
 * @phpstan-import-type Parsed from StatementParser
 */
final readonly class BankStatements
{
    public const MAX_LINES = 5000;

    public function __construct(private StatementParser $parser, private Accounts $accounts, private AuditTrail $audit) {}

    /** @return list<BankAccount> */
    public function accounts(string $companyId): array
    {
        return array_values(BankAccount::query()->where('company_id', $companyId)->orderBy('name')->get()->all());
    }

    public function find(string $id): BankAccount
    {
        return BankAccount::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That bank account isn’t here.');
    }

    /**
     * Add a bank account. With no chart account given it uses the books' main
     * Bank account if that one is free, otherwise it makes the next 10xx account.
     */
    public function add(string $companyId, string $bank, string $name, ?string $last4, ?string $accountId): BankAccount
    {
        return DB::transaction(function () use ($companyId, $bank, $name, $last4, $accountId): BankAccount {
            if ($accountId !== null) {
                $account = $this->accounts->find($accountId);
                if ($account->company_id !== $companyId || $account->subtype !== 'bank' || $account->archived_at !== null) {
                    throw new ProblemException(422, 'not-a-bank-account', 'Pick a bank account', 'Only open accounts of the “Bank” kind can be linked to a bank.');
                }
            } else {
                $main = $this->accounts->system($companyId, 'bank');
                $account = BankAccount::query()->where('account_id', $main->id)->exists() ? $this->newChartAccount($companyId, $name) : $main;
            }
            if (BankAccount::query()->where('account_id', $account->id)->exists()) {
                throw new ProblemException(409, 'already-linked', 'Already linked', "“{$account->name}” is already linked to a bank account.");
            }
            $bankAccount = BankAccount::query()->create(['company_id' => $companyId, 'account_id' => $account->id, 'bank' => $bank, 'name' => $name, 'number_last4' => $last4]);
            $this->audit->record('accounting.bank_account.added', 'bank_account', $bankAccount->id, changes: ['after' => ['bank' => $bank, 'name' => $name]], companyId: $companyId);

            return $bankAccount;
        });
    }

    public function rename(BankAccount $bankAccount, string $name, ?string $last4): BankAccount
    {
        $before = $bankAccount->only(['name', 'number_last4']);
        $bankAccount->update(['name' => $name, 'number_last4' => $last4]);
        if ($before !== $bankAccount->only(['name', 'number_last4'])) {
            $this->audit->record('accounting.bank_account.changed', 'bank_account', $bankAccount->id, changes: ['before' => $before, 'after' => $bankAccount->only(['name', 'number_last4'])],
                companyId: $bankAccount->company_id);
        }

        return $bankAccount;
    }

    /**
     * Read a statement without saving: what we found, how columns were read, and which lines are new.
     *
     * @param  Mapping|null  $mapping
     * @return array{format: string, headers: list<string>, mapping: Mapping|null, lines: list<array{date: string, description: string, reference: string|null, amount_minor: int, balance_minor: int|null, fitid: string|null, duplicate: bool}>, errors: list<array{row: int, problem: string}>, new: int, duplicates: int, date_from: string|null, date_to: string|null}
     */
    public function preview(BankAccount $bankAccount, string $content, ?array $mapping): array
    {
        $parsed = $this->parser->parse($content, $mapping);
        if (count($parsed['lines']) > self::MAX_LINES) {
            throw new ProblemException(422, 'too-many-lines', 'That’s a big statement', 'Bring in up to '.number_format(self::MAX_LINES, 0, '.', ' ').' transactions at a time. Download a shorter date range from your bank.');
        }
        $prints = self::fingerprints($parsed['lines']);
        $existing = $prints === [] ? [] : array_flip(BankLine::query()->where('bank_account_id', $bankAccount->id)->whereIn('fingerprint', $prints)->pluck('fingerprint')->all());
        $lines = [];
        $new = 0;
        foreach ($parsed['lines'] as $i => $line) {
            $duplicate = isset($existing[$prints[$i]]);
            $new += $duplicate ? 0 : 1;
            $lines[] = [...$line, 'duplicate' => $duplicate];
        }
        $dates = array_column($parsed['lines'], 'date');

        return [...$parsed, 'lines' => $lines, 'new' => $new, 'duplicates' => count($lines) - $new,
            'date_from' => $dates === [] ? null : min($dates), 'date_to' => $dates === [] ? null : max($dates)];
    }

    /**
     * Save the new lines of a statement.
     *
     * @param  Mapping|null  $mapping
     */
    public function import(BankAccount $bankAccount, string $content, ?string $fileName, ?array $mapping, ?string $userId): BankImport
    {
        $preview = $this->preview($bankAccount, $content, $mapping);
        if ($preview['lines'] === []) {
            throw new ProblemException(422, 'nothing-to-import', 'Nothing to bring in', $preview['errors'][0]['problem'] ?? 'We couldn’t find any transactions in this file.');
        }

        return $this->store($bankAccount, $preview['format'], $fileName, $preview['lines'], $userId);
    }

    /**
     * Save parsed lines (from a file or, in 33C, a bank feed); duplicates are skipped.
     *
     * @param  list<Parsed>  $lines
     */
    public function store(BankAccount $bankAccount, string $source, ?string $fileName, array $lines, ?string $userId): BankImport
    {
        return DB::transaction(function () use ($bankAccount, $source, $fileName, $lines, $userId): BankImport {
            $prints = self::fingerprints($lines);
            $now = Carbon::now();
            $import = BankImport::query()->create(['company_id' => $bankAccount->company_id, 'bank_account_id' => $bankAccount->id, 'source' => $source,
                'file_name' => $fileName !== null ? mb_substr(basename($fileName), 0, 160) : null, 'added' => 0, 'duplicates' => 0, 'created_by' => $userId]);
            $rows = [];
            foreach ($lines as $i => $line) {
                $rows[$prints[$i]] = ['id' => (string) Str::uuid7(), 'group_id' => $bankAccount->group_id, 'company_id' => $bankAccount->company_id,
                    'bank_account_id' => $bankAccount->id, 'import_id' => $import->id, 'date' => $line['date'], 'description' => $line['description'],
                    'reference' => $line['reference'], 'amount_minor' => $line['amount_minor'], 'balance_minor' => $line['balance_minor'],
                    'fingerprint' => $prints[$i], 'status' => 'new', 'created_at' => $now, 'updated_at' => $now];
            }
            $added = 0;
            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                $added += DB::table('acc_bank_lines')->insertOrIgnore($chunk);
            }
            $dates = array_column($lines, 'date');
            $import->update(['added' => $added, 'duplicates' => count($lines) - $added, 'date_from' => $dates === [] ? null : min($dates), 'date_to' => $dates === [] ? null : max($dates)]);
            $this->audit->record('accounting.bank_statement.imported', 'bank_account', $bankAccount->id,
                changes: ['after' => ['source' => $source, 'added' => $added, 'duplicates' => count($lines) - $added]], companyId: $bankAccount->company_id);

            return $import;
        });
    }

    /**
     * Lines for one account, newest first.
     *
     * @return array{lines: list<BankLine>, total: int}
     */
    public function lines(BankAccount $bankAccount, ?string $status, ?string $search, int $limit, int $offset): array
    {
        $query = BankLine::query()->where('bank_account_id', $bankAccount->id)
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->when($search !== null && $search !== '', function ($q) use ($search): void {
                $like = '%'.addcslashes((string) $search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('description', 'ilike', $like)->orWhere('reference', 'ilike', $like));
            });
        $total = (clone $query)->count();

        return ['lines' => array_values($query->orderByDesc('date')->orderByDesc('id')->limit($limit)->offset($offset)->get()->all()), 'total' => $total];
    }

    /** @return array{new: int, matched: int, ignored: int, last_date: string|null, statement_balance_minor: int|null} */
    public function summary(BankAccount $bankAccount): array
    {
        /** @var array<string, int> $counts */
        $counts = BankLine::query()->where('bank_account_id', $bankAccount->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n): int => (int) $n)->all();
        $last = BankLine::query()->where('bank_account_id', $bankAccount->id)->orderByDesc('date')->orderByDesc('id')->first();

        return ['new' => $counts['new'] ?? 0, 'matched' => $counts['matched'] ?? 0, 'ignored' => $counts['ignored'] ?? 0,
            'last_date' => $last?->date->toDateString(), 'statement_balance_minor' => $last?->balance_minor];
    }

    /** @return list<BankImport> */
    public function imports(BankAccount $bankAccount): array
    {
        return array_values(BankImport::query()->where('bank_account_id', $bankAccount->id)->orderByDesc('created_at')->limit(20)->get()->all());
    }

    public function findLine(string $id): BankLine
    {
        return BankLine::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That bank line isn’t here.');
    }

    /** Leave a line out of matching (a transfer already in, a duplicate the bank sent), with an optional note. */
    public function ignore(BankLine $line, ?string $note, ?string $userId): BankLine
    {
        if ($line->status === 'matched') {
            throw new ProblemException(409, 'line-matched', 'This line is matched', 'Undo the match first.');
        }
        $line->update(['status' => 'ignored', 'note' => $note, 'matched_by' => $userId, 'matched_at' => Carbon::now()]);
        $this->audit->record('accounting.bank_line.ignored', 'bank_line', $line->id, changes: ['after' => ['note' => $note]], companyId: $line->company_id);

        return $line;
    }

    public function restore(BankLine $line): BankLine
    {
        if ($line->status === 'ignored') {
            $line->update(['status' => 'new', 'note' => null, 'matched_by' => null, 'matched_at' => null]);
            $this->audit->record('accounting.bank_line.restored', 'bank_line', $line->id, companyId: $line->company_id);
        }

        return $line;
    }

    /** Remove a whole import's unmatched lines (the wrong account's statement, say). */
    public function undoImport(BankImport $import): int
    {
        if (BankLine::query()->where('import_id', $import->id)->where('status', 'matched')->exists()) {
            throw new ProblemException(409, 'import-has-matches', 'Some lines are matched', 'Undo the matches on this statement first, then remove it.');
        }

        return DB::transaction(function () use ($import): int {
            $removed = BankLine::query()->where('import_id', $import->id)->delete();
            $import->update(['added' => 0]);
            $this->audit->record('accounting.bank_statement.removed', 'bank_account', $import->bank_account_id, changes: ['before' => ['import' => $import->id, 'lines' => $removed]], companyId: $import->company_id);

            return (int) $removed;
        });
    }

    public function findImport(string $id): BankImport
    {
        return BankImport::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That statement isn’t here.');
    }

    /**
     * @param  list<array{date: string, description: string, amount_minor: int, fitid?: string|null}>  $lines
     * @return list<string>
     */
    public static function fingerprints(array $lines): array
    {
        $seen = [];
        $prints = [];
        foreach ($lines as $line) {
            if (($line['fitid'] ?? null) !== null && $line['fitid'] !== '') {
                $prints[] = hash('sha256', 'fitid|'.$line['fitid']);

                continue;
            }
            $base = $line['date'].'|'.$line['amount_minor'].'|'.mb_strtolower(preg_replace('/\s+/', ' ', trim($line['description'])) ?? '');
            $n = $seen[$base] = ($seen[$base] ?? 0) + 1;
            $prints[] = hash('sha256', $base.'|'.$n);
        }

        return $prints;
    }

    private function newChartAccount(string $companyId, string $name): Account
    {
        $codes = Account::query()->where('company_id', $companyId)->where('code', '~', '^10[0-9]{2}$')->pluck('code')->map(fn ($c): int => (int) $c)->all();
        $code = 1010;
        while (in_array($code, $codes, true) && $code < 1099) {
            $code += 10;
        }

        return $this->accounts->create($companyId, ['code' => (string) $code, 'name' => mb_substr($name, 0, 80), 'type' => 'asset', 'subtype' => 'bank']);
    }
}
