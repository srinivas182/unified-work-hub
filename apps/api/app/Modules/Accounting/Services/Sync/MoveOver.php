<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Sync;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\SyncConnection;
use App\Modules\Accounting\Models\SyncLink;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Accounting\Services\Banking\StatementParser;
use App\Modules\Accounting\Services\Books;
use App\Modules\Accounting\Services\Ledger;
use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * Moving over from Xero, Sage or QuickBooks (Sprint 36C, ADR-0101): bring the
 * customers, the invoices still owed from before the books start here, and
 * the opening balances; then run both side by side and compare month by
 * month until it's safe to switch.
 *
 * @phpstan-import-type BalanceRow from AccountingProvider
 *
 * @phpstan-type Proposal array{as_at: string, source: string, rows: list<array{code: string, name: string, amount_minor: int, account_id: string|null, matched_by: string|null, folds: bool}>, debits_minor: int, credits_minor: int, unmatched: int}
 */
final readonly class MoveOver
{
    private const MAX_PAGES = 20;

    public function __construct(
        private AccountingSync $sync,
        private SyncProviders $providers,
        private SalesDocuments $sales,
        private ClientDirectory $clients,
        private Books $books,
        private Accounts $accounts,
        private Ledger $ledger,
    ) {}

    /** @return array{brought: int} customers added to the client list (the ones already there are left as they are) */
    public function customers(SyncConnection $c): array
    {
        $p = $this->providers->get($c->provider);
        $session = $this->sync->sessionFor($c);
        $brought = 0;
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $rows = $p->customers($session, $page);
            if ($rows === []) {
                break;
            }
            foreach ($rows as $row) {
                $known = $row['email'] !== null ? $this->clients->findByContact($row['email'], null) : null;
                if ($known === null) {
                    $brought++;
                }
                $this->clients->remember(mb_substr($row['name'], 0, 200), $row['email'], null, $c->company_id);
            }
        }

        return ['brought' => $brought];
    }

    /**
     * Invoices dated before the books start here that are still owed there: issued here with their numbers and what was
     * already paid, so customers and ageing are right from day one. They aren't posted (the opening balances cover them),
     * and later payments on them sync as usual.
     *
     * @return array{brought: int, owed_minor: int}
     */
    public function unpaidInvoices(SyncConnection $c): array
    {
        $p = $this->providers->get($c->provider);
        $session = $this->sync->sessionFor($c);
        $start = $this->books->get($c->company_id)->starts_on->toDateString();
        $brought = $owed = 0;
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $rows = $p->openInvoices($session, $start, $page);
            if ($rows === []) {
                break;
            }
            foreach ($rows as $r) {
                if ($r['lines'] === [] || $this->linked($c, $r['id'])) {
                    continue;
                }
                $id = $this->sales->importInvoice($c->company_id, ['number' => $r['number'] !== '' ? $r['number'] : $p->name().' invoice', 'issued_on' => $r['date'], 'due_on' => $r['due_date'],
                    'client_name' => $r['contact_name'], 'client_email' => $r['contact_email'], 'reference' => $r['reference'], 'source' => $p->name(), 'lines' => $r['lines']]);
                $paid = $r['total_minor'] - $r['due_minor'];
                if ($paid > 0) {
                    $this->sales->recordSyncedPayment($id, $paid, $r['date'], 'Paid before moving over', $p->name());
                }
                SyncLink::query()->create(['company_id' => $c->company_id, 'provider' => $c->provider, 'kind' => 'invoice', 'local_id' => $id, 'remote_id' => $r['id'],
                    'origin' => 'there', 'label' => mb_substr($r['number'], 0, 200), 'amount_minor' => $r['total_minor'], 'synced_at' => Carbon::now()]);
                $brought++;
                $owed += $r['due_minor'];
            }
        }

        return ['brought' => $brought, 'owed_minor' => $owed];
    }

    /**
     * The other system's balances the day before the books start here, matched to this chart by code and then by name.
     *
     * @return Proposal
     */
    public function openingFromConnection(SyncConnection $c): array
    {
        $p = $this->providers->get($c->provider);
        $asAt = $this->asAt($c->company_id);
        $rows = $p->trialBalance($this->sync->sessionFor($c), $asAt);
        if ($rows === null) {
            throw new ProblemException(422, 'no-trial-balance', $p->name().' can’t send its balances', 'Export the trial balance from '.$p->name().' as a CSV file and bring it in here instead.');
        }

        return $this->propose($c->company_id, $rows, $p->name(), $asAt);
    }

    /**
     * Balances from a trial balance file (any system): code, name, and debit and credit (or one balance column).
     *
     * @return Proposal
     */
    public function openingFromFile(string $companyId, string $content): array
    {
        return $this->propose($companyId, self::parseTrialBalance($content), 'your file', $this->asAt($companyId));
    }

    /**
     * Set the opening balances from the rows the person checked. Income and costs from before the books start are added up into
     * retained earnings; anything left over goes to the opening balances account, as with balances typed in.
     *
     * @param  list<array{account_id: string, amount_minor: int}>  $rows
     */
    public function applyOpening(string $companyId, array $rows, string $by): ?Entry
    {
        $chart = [];
        foreach ($this->accounts->list($companyId) as $a) {
            $chart[$a->id] = $a;
        }
        $retained = $this->accounts->system($companyId, 'retained_earnings');
        $amounts = [];
        foreach ($rows as $row) {
            $account = $chart[$row['account_id']] ?? throw new ProblemException(422, 'validation', 'Choose an account', 'Choose one of your accounts for each line.');
            $target = in_array($account->type, ['income', 'expense'], true) ? $retained->id : $account->id;
            $amounts[$target] = ($amounts[$target] ?? 0) + $row['amount_minor'];
        }

        return $this->ledger->openingBalances($companyId, $amounts, $by, $this->accounts);
    }

    /**
     * A month side by side: invoices here and there, which match, which are only on one side, and which differ.
     *
     * @return array{month: string, from: string, to: string, here: array{count: int, total_minor: int}, there: array{count: int, total_minor: int}, matched: int,
     *               only_here: list<array{number: string, date: string, total_minor: int}>, only_there: list<array{number: string, date: string, total_minor: int}>,
     *               different: list<array{number: string, here_minor: int, there_minor: int}>, in_step: bool}
     */
    public function compare(SyncConnection $c, string $month): array
    {
        $from = CarbonImmutable::parse($month.'-01');
        $to = $from->endOfMonth();
        $p = $this->providers->get($c->provider);
        $session = $this->sync->sessionFor($c);
        $there = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $rows = $p->invoicesBetween($session, $from->toDateString(), $to->toDateString(), $page);
            if ($rows === []) {
                break;
            }
            array_push($there, ...$rows);
        }
        $here = $this->sales->invoicesBetween($c->company_id, $from->toDateString(), $to->toDateString());
        $links = SyncLink::query()->where('company_id', $c->company_id)->where('provider', $c->provider)->where('kind', 'invoice')
            ->whereIn('local_id', array_column($here, 'id'))->pluck('remote_id', 'local_id')->all();
        $thereById = [];
        $thereByNumber = [];
        foreach ($there as $t) {
            $thereById[$t['id']] = $t;
            $thereByNumber[$t['number']] = $t;
        }
        $used = [];
        $matched = 0;
        $onlyHere = $different = [];
        foreach ($here as $h) {
            $t = isset($links[$h['id']]) ? ($thereById[(string) $links[$h['id']]] ?? null) : ($thereByNumber[$h['number']] ?? null);
            if ($t === null) {
                $onlyHere[] = ['number' => $h['number'], 'date' => $h['issued_on'], 'total_minor' => $h['total_minor']];

                continue;
            }
            $used[$t['id']] = true;
            if ($t['total_minor'] !== $h['total_minor']) {
                $different[] = ['number' => $h['number'], 'here_minor' => $h['total_minor'], 'there_minor' => $t['total_minor']];
            } else {
                $matched++;
            }
        }
        $onlyThere = array_values(array_map(static fn (array $t): array => ['number' => $t['number'], 'date' => $t['date'], 'total_minor' => $t['total_minor']],
            array_filter($there, static fn (array $t): bool => ! isset($used[$t['id']]))));

        return [
            'month' => $from->format('F Y'), 'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'here' => ['count' => count($here), 'total_minor' => array_sum(array_column($here, 'total_minor'))],
            'there' => ['count' => count($there), 'total_minor' => array_sum(array_column($there, 'total_minor'))],
            'matched' => $matched, 'only_here' => $onlyHere, 'only_there' => $onlyThere, 'different' => $different,
            'in_step' => $onlyHere === [] && $onlyThere === [] && $different === [],
        ];
    }

    /**
     * @param  list<BalanceRow>  $rows
     * @return Proposal
     */
    private function propose(string $companyId, array $rows, string $source, string $asAt): array
    {
        $chart = $this->accounts->list($companyId);
        $byCode = $byName = [];
        foreach ($chart as $a) {
            $byCode[mb_strtolower($a->code)] = $a;
            $byName[self::key($a->name)] = $a;
        }
        $out = [];
        foreach ($rows as $r) {
            $account = null;
            $how = null;
            if ($r['code'] !== '' && isset($byCode[mb_strtolower($r['code'])])) {
                [$account, $how] = [$byCode[mb_strtolower($r['code'])], 'code'];
            } elseif (isset($byName[self::key($r['name'])])) {
                [$account, $how] = [$byName[self::key($r['name'])], 'name'];
            }
            $out[] = ['code' => $r['code'], 'name' => $r['name'], 'amount_minor' => $r['amount_minor'], 'account_id' => $account?->id, 'matched_by' => $how,
                'folds' => $account instanceof Account && in_array($account->type, ['income', 'expense'], true)];
        }

        return ['as_at' => $asAt, 'source' => $source, 'rows' => $out,
            'debits_minor' => array_sum(array_map(static fn (array $r): int => max($r['amount_minor'], 0), $out)),
            'credits_minor' => array_sum(array_map(static fn (array $r): int => max(-$r['amount_minor'], 0), $out)),
            'unmatched' => count(array_filter($out, static fn (array $r): bool => $r['account_id'] === null))];
    }

    /**
     * Code, name, debit and credit (or a balance) from a CSV export, whatever the column names.
     *
     * @return list<BalanceRow>
     */
    public static function parseTrialBalance(string $content): array
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', $content) ?: [], static fn (string $l): bool => trim($l) !== ''));
        if ($lines === []) {
            throw new ProblemException(422, 'empty-file', 'The file is empty', 'Export the trial balance as a CSV file and try again.');
        }
        $delimiter = ',';
        $best = 0;
        foreach ([',', ';', "\t"] as $d) {
            if (substr_count($lines[0], $d) > $best) {
                [$delimiter, $best] = [$d, substr_count($lines[0], $d)];
            }
        }
        $head = array_map(static fn ($h): string => mb_strtolower(trim((string) $h)), str_getcsv($lines[0], $delimiter, '"', ''));
        // Exact column names first, then names that contain the word; a column is used once.
        $taken = [];
        $find = static function (array $words) use ($head, &$taken): ?int {
            foreach ([true, false] as $exact) {
                foreach ($words as $w) {
                    foreach ($head as $i => $h) {
                        if (! in_array($i, $taken, true) && ($exact ? $h === $w : str_contains($h, $w))) {
                            $taken[] = $i;

                            return $i;
                        }
                    }
                }
            }

            return null;
        };
        $code = $find(['account code', 'code', 'number', 'acc no']);
        $name = $find(['account name', 'account', 'name', 'description']);
        $debit = $find(['debit', 'dr']);
        $credit = $find(['credit', 'cr']);
        $balance = $find(['balance', 'amount', 'closing']);
        if ($name === null || ($debit === null && $balance === null)) {
            throw new ProblemException(422, 'unreadable', 'We couldn’t read the columns', 'The file needs an account name, and either debit and credit columns or a balance column.');
        }
        $out = [];
        foreach (array_slice($lines, 1) as $line) {
            $cells = str_getcsv($line, $delimiter, '"', '');
            $label = trim((string) ($cells[$name] ?? ''));
            if ($label === '' || preg_match('/^total/i', $label) === 1) {
                continue;
            }
            $amount = $debit !== null
                ? (StatementParser::amount((string) ($cells[$debit] ?? '')) ?? 0) - (StatementParser::amount((string) ($cells[$credit ?? -1] ?? '')) ?? 0)
                : (StatementParser::amount((string) ($cells[(int) $balance] ?? '')) ?? 0);
            $rowCode = $code !== null && $code !== $name ? trim((string) ($cells[$code] ?? '')) : '';
            if ($rowCode === '' && preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/', $label, $m) === 1) {
                [$label, $rowCode] = [trim($m[1]), trim($m[2])];
            }
            if ($amount !== 0) {
                $out[] = ['code' => mb_substr($rowCode, 0, 20), 'name' => mb_substr($label, 0, 200), 'amount_minor' => $amount];
            }
        }
        if ($out === []) {
            throw new ProblemException(422, 'unreadable', 'No balances found', 'We found no accounts with a balance in the file.');
        }

        return $out;
    }

    private function asAt(string $companyId): string
    {
        return $this->books->get($companyId)->starts_on->copy()->subDay()->toDateString();
    }

    private function linked(SyncConnection $c, string $remoteId): bool
    {
        return SyncLink::query()->where('company_id', $c->company_id)->where('provider', $c->provider)->where('kind', 'invoice')->where('remote_id', $remoteId)->exists();
    }

    private static function key(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower($name));
    }
}
