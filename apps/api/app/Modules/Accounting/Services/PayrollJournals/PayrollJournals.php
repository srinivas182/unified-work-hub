<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\PayrollJournals;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\PayrollSource;
use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Accounting\Services\Ledger;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Integrations\Contracts\IntegrationConnections;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;

/**
 * Payroll run elsewhere, into the books (Sprint 38D, ADR-0108):
 *
 * - SimplePay: each pay run's accounting lines, read with the company's API key;
 * - any other payroll (Sage Payroll, PaySpace, VIP…): its journal export as a CSV.
 *
 * Each line lands on an account chosen once and remembered by its label, with
 * sensible first guesses (salaries; PAYE, UIF and SDL owed; deductions owed;
 * salaries owed). Each pay run is posted once.
 *
 * @phpstan-type Line array{side: string, category: string, label: string, amount_minor: int}
 */
final readonly class PayrollJournals
{
    public function __construct(
        private AccountingAccess $access,
        private IntegrationConnections $integrations,
        private Accounts $accounts,
        private Ledger $ledger,
        private AuditTrail $audit,
    ) {}

    /** @return array<string, mixed> */
    public function status(string $companyId): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'Only people who see the books can see payroll journals.');
        $source = PayrollSource::query()->where('company_id', $companyId)->first();
        $client = $this->client($companyId);
        $out = ['simplepay' => $client !== null, 'source' => $source?->external_client_id !== null ? ['id' => $source->external_client_id, 'name' => $source->external_client_name] : null,
            'clients' => [], 'runs' => []];
        if ($client === null) {
            return $out;
        }
        if ($out['source'] === null) {
            $out['clients'] = $client->clients();

            return $out;
        }
        $live = Entry::query()->where('company_id', $companyId)->where('kind', 'payroll_import')->where('source_type', 'simplepay_run')->whereNull('reversed_by_id')->pluck('id', 'source_id')->all();
        $runs = $client->runs((string) $source?->external_client_id);
        usort($runs, static fn (array $a, array $b): int => strcmp($b['period_end'], $a['period_end']));
        $out['runs'] = array_map(static fn (array $r): array => [...$r, 'label' => ($r['special'] ? 'Extra run, ' : '').CarbonImmutable::parse($r['period_end'])->format('j M Y'),
            'total_minor' => (int) round($r['total'] * 100), 'entry_id' => self::liveFor($live, 'simplepay_run', $r['id'])], array_slice($runs, 0, 24));

        return $out;
    }

    public function choose(string $companyId, string $clientId): PayrollSource
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'Only people who set up the books can choose where payroll comes from.');
        $client = $this->client($companyId) ?? throw new ProblemException(409, 'not-connected', 'Connect SimplePay first', 'Add SimplePay on the Integrations page.');
        $match = collect($client->clients())->firstWhere('id', $clientId) ?? throw new ProblemException(422, 'no-client', 'Not found', 'That company isn’t in SimplePay.');
        $source = PayrollSource::query()->firstOrNew(['company_id' => $companyId]);
        $source->fill(['provider' => 'simplepay', 'external_client_id' => $match['id'], 'external_client_name' => $match['name']])->save();
        $this->audit->record('accounting.payroll_source.chosen', 'company', $companyId, $companyId, ['after' => ['simplepay' => $match['name']]]);

        return $source;
    }

    /**
     * What a SimplePay pay run would post, with where each line lands.
     *
     * @return array<string, mixed>
     */
    public function preview(string $companyId, string $runId): array
    {
        $this->access->assert(Permissions::POST, $companyId, 'Only people who post to the books can bring in payroll.');
        [$client, $source] = $this->connected($companyId);
        $run = collect($client->runs((string) $source->external_client_id))->firstWhere('id', $runId)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That pay run isn’t in SimplePay.');

        return $this->lines($companyId, $client->accounting($runId), $run['period_end'], 'SimplePay pay run, '.CarbonImmutable::parse($run['period_end'])->format('j M Y'));
    }

    /**
     * Post a SimplePay pay run, remembering where each label lands.
     *
     * @param  array<string, string>  $mappings  "debit: Basic Salary" => account id
     */
    public function import(string $companyId, string $runId, array $mappings): Entry
    {
        $preview = $this->preview($companyId, $runId);

        return $this->once($companyId, 'simplepay_run', $runId, fn (string $id): Entry => $this->post($companyId, $preview, $mappings, ['type' => 'simplepay_run', 'id' => $id]));
    }

    /**
     * Read another payroll's journal export: a description column and debit and credit columns
     * (or one amount column, debits positive).
     *
     * @return array<string, mixed>
     */
    public function previewFile(string $companyId, string $csv, string $date, string $memo): array
    {
        $this->access->assert(Permissions::POST, $companyId, 'Only people who post to the books can bring in payroll.');

        return $this->lines($companyId, self::parse($csv), $date, $memo);
    }

    /** @param  array<string, string>  $mappings */
    public function importFile(string $companyId, string $csv, string $date, string $memo, array $mappings): Entry
    {
        $preview = $this->previewFile($companyId, $csv, $date, $memo);

        return $this->once($companyId, 'payroll_file', substr(hash('sha256', $date.'|'.$csv), 0, 32), fn (string $id): Entry => $this->post($companyId, $preview, $mappings,
            ['type' => 'payroll_file', 'id' => $id]));
    }

    /**
     * @return list<array{side: string, category: string, label: string, amount_minor: int}>
     */
    public static function parse(string $csv): array
    {
        $rows = array_values(array_filter(array_map(static fn (string $l): array => str_getcsv($l, ',', '"', ''), preg_split('/\r\n|\n|\r/', trim($csv)) ?: []),
            static fn (array $r): bool => count(array_filter($r, static fn ($c): bool => trim((string) $c) !== '')) > 0));
        if (count($rows) < 2) {
            throw new ProblemException(422, 'empty-file', 'Nothing to read', 'The file needs a heading row and at least one line.');
        }
        $head = array_map(static fn ($h): string => mb_strtolower(trim((string) $h)), $rows[0]);
        $find = static function (array $names) use ($head): ?int {
            foreach ($names as $n) { // the first name on the list wins: "description" before "account"
                foreach ($head as $i => $h) {
                    if ($h === $n || str_contains($h, $n)) {
                        return $i;
                    }
                }
            }

            return null;
        };
        $label = $find(['description', 'account name', 'label', 'item', 'account']);
        $debit = $find(['debit']);
        $credit = $find(['credit']);
        $amount = $debit === null && $credit === null ? $find(['amount', 'value']) : null;
        if ($label === null || ($debit === null && $credit === null && $amount === null)) {
            throw new ProblemException(422, 'columns', 'Columns not found', 'The file needs a description column, and debit and credit columns (or one amount column).');
        }
        $money = static fn ($v): int => (int) round((float) str_replace([' ', 'R', ','], ['', '', '.'], (string) $v) * 100);
        $out = [];
        foreach (array_slice($rows, 1) as $r) {
            $name = trim((string) ($r[$label] ?? ''));
            if ($name === '' || str_contains(mb_strtolower($name), 'total')) {
                continue;
            }
            $d = $debit !== null ? $money($r[$debit] ?? 0) : 0;
            $c = $credit !== null ? $money($r[$credit] ?? 0) : 0;
            if ($amount !== null) {
                $a = $money($r[$amount] ?? 0);
                [$d, $c] = $a >= 0 ? [$a, 0] : [0, -$a];
            }
            foreach ([['debit', $d], ['credit', $c]] as [$side, $m]) {
                if ($m > 0) {
                    $out[] = ['side' => $side, 'category' => '', 'label' => mb_substr($name, 0, 80), 'amount_minor' => $m];
                }
            }
        }
        if ($out === []) {
            throw new ProblemException(422, 'empty-file', 'Nothing to read', 'No lines with amounts were found.');
        }

        return $out;
    }

    /**
     * @param  list<array{side: string, category: string, label: string, amount_minor: int}>  $lines
     * @return array<string, mixed>
     */
    private function lines(string $companyId, array $lines, string $date, string $memo): array
    {
        $saved = PayrollSource::query()->where('company_id', $companyId)->first()->mappings ?? [];
        $accounts = Account::query()->where('company_id', $companyId)->whereNull('archived_at')->get()->keyBy('id');
        $out = [];
        foreach ($lines as $l) {
            $key = self::key($l);
            $id = $saved[$key] ?? null;
            $id = $id !== null && isset($accounts[$id]) ? $id : $this->guess($companyId, $l);
            $a = $accounts[$id] ?? Account::query()->find($id);
            $out[] = [...$l, 'key' => $key, 'account_id' => $id, 'account' => $a !== null ? $a->code.' '.$a->name : '', 'remembered' => isset($saved[$key])];
        }
        $debits = array_sum(array_map(static fn (array $l): int => $l['side'] === 'debit' ? $l['amount_minor'] : 0, $out));
        $credits = array_sum(array_map(static fn (array $l): int => $l['side'] === 'credit' ? $l['amount_minor'] : 0, $out));

        return ['date' => $date, 'memo' => $memo, 'lines' => $out, 'debits_minor' => $debits, 'credits_minor' => $credits, 'balanced' => $debits === $credits];
    }

    /**
     * A payroll line is known by its side and label: the company's UIF is both a cost (debit) and owed to SARS (credit).
     *
     * @param  array{side: string, label: string}  $l
     */
    private static function key(array $l): string
    {
        return $l['side'].': '.$l['label'];
    }

    /** @param  array{side: string, category: string, label: string, amount_minor: int}  $l */
    private function guess(string $companyId, array $l): string
    {
        $t = mb_strtolower($l['label'].' '.$l['category']);
        if ($l['side'] === 'debit') {
            return $this->accounts->system($companyId, 'salaries')->id;
        }
        if (preg_match('/paye|tax|uif|sdl|skills/', $t) === 1) {
            return $this->accounts->system($companyId, 'payroll_taxes')->id;
        }
        if (preg_match('/\bnett?\b|net pay|nett pay|salar(y|ies) (owed|payable|control)|wages payable|bank/', $t) === 1) {
            return $this->accounts->system($companyId, 'salaries_payable')->id;
        }

        return $this->accounts->payrollDeductions($companyId)->id;
    }

    /**
     * @param  array<string, mixed>  $preview
     * @param  array<string, string>  $mappings
     * @param  array{type: string, id: string}  $source
     */
    private function post(string $companyId, array $preview, array $mappings, array $source): Entry
    {
        if (! $preview['balanced']) {
            throw new ProblemException(422, 'unbalanced', 'Debits and credits don’t match', 'The payroll’s lines don’t add up. Check the file or the pay run in your payroll.');
        }
        $valid = Account::query()->where('company_id', $companyId)->whereNull('archived_at')->pluck('id')->flip();
        $remember = [];
        $lines = [];
        /** @var array{side: string, label: string, amount_minor: int, account_id: string} $l */
        foreach ($preview['lines'] as $l) {
            $key = self::key($l);
            $id = $mappings[$key] ?? $l['account_id'];
            if (! isset($valid[$id])) {
                throw new ProblemException(422, 'account', 'Choose an account', 'Pick where “'.$l['label'].'” lands.');
            }
            $remember[$key] = $id;
            $lines[] = ['account_id' => $id, 'debit_minor' => $l['side'] === 'debit' ? $l['amount_minor'] : 0, 'credit_minor' => $l['side'] === 'credit' ? $l['amount_minor'] : 0,
                'description' => $l['label'], 'contact_type' => null, 'contact_id' => null, 'vat_code' => null];
        }
        $src = PayrollSource::query()->firstOrNew(['company_id' => $companyId]);
        $src->fill(['mappings' => [...($src->mappings ?? []), ...$remember]])->save();
        $entry = $this->ledger->post($companyId, (string) $preview['date'], 'payroll_import', (string) $preview['memo'], $lines, $source, $this->access->userId());
        $this->audit->record('accounting.payroll_journal.imported', 'entry', $entry->id, $companyId, ['after' => ['memo' => $preview['memo'], 'total_minor' => $preview['debits_minor']]]);

        return $entry;
    }

    /**
     * Post a source once. If it was posted and then reversed (say, to fix where a line landed),
     * it can come in again under a numbered source.
     *
     * @param  callable(string): Entry  $post
     */
    private function once(string $companyId, string $type, string $id, callable $post): Entry
    {
        $tries = array_map(static fn (int $n): string => self::sourceId($type, $id, $n), range(0, 20));
        $all = Entry::query()->where('company_id', $companyId)->where('kind', 'payroll_import')->where('source_type', $type)->whereIn('source_id', $tries)->get();
        $live = $all->first(fn (Entry $e): bool => $e->reversed_by_id === null);

        return $live ?? $post(self::sourceId($type, $id, $all->count()));
    }

    /** Entries keep their source as a UUID: one made from the outside id (and how many times it came in before). */
    private static function sourceId(string $type, string $id, int $n): string
    {
        $h = hash('sha256', $type.':'.$id.($n > 0 ? ':'.$n : ''));

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-5'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }

    /** @param  array<string, string>  $live  source id => entry id */
    private static function liveFor(array $live, string $type, string $id): ?string
    {
        foreach (range(0, 20) as $n) {
            if (isset($live[self::sourceId($type, $id, $n)])) {
                return $live[self::sourceId($type, $id, $n)];
            }
        }

        return null;
    }

    private function client(string $companyId): ?SimplePayClient
    {
        $c = $this->integrations->for($companyId, 'simplepay');

        return $c !== null && ($c['credentials']['api_key'] ?? '') !== '' ? new SimplePayClient($c['credentials']['api_key']) : null;
    }

    /** @return array{0: SimplePayClient, 1: PayrollSource} */
    private function connected(string $companyId): array
    {
        $client = $this->client($companyId) ?? throw new ProblemException(409, 'not-connected', 'Connect SimplePay first', 'Add SimplePay on the Integrations page.');
        $source = PayrollSource::query()->where('company_id', $companyId)->whereNotNull('external_client_id')->first()
            ?? throw new ProblemException(409, 'no-client', 'Choose the SimplePay company', 'Choose which SimplePay company this is first.');

        return [$client, $source];
    }
}
