<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\BankLine;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Purchasing\Contracts\PurchaseDocuments;
use App\Modules\Purchasing\Contracts\SupplierPayments;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Who owes what, and to whom we owe (Sprint 34A, ADR-0093).
 *
 * Ageing comes from the documents still open on a date (client invoices less
 * credit notes and payments; supplier invoices less what the bank paid), in
 * buckets by due date or by invoice date. It is checked against the Debtors
 * or Creditors account in the books on the same date; anything posted there
 * that isn't a document (opening balances, journals) is shown, so the two
 * always reconcile in plain sight.
 *
 * A customer's or supplier's account is read straight from the ledger: every
 * line on Debtors or Creditors for that contact, with a running balance.
 *
 * @phpstan-type Item array{id: string, number: string, kind: string, date: string, due_on: string, total_minor: int, owed_minor: int, days: int, bucket: string, link: string|null}
 * @phpstan-type Row array{contact_id: string|null, name: string, total_minor: int, buckets: array<string, int>, oldest_days: int, items: list<Item>}
 */
final readonly class Ageing
{
    public const BUCKETS = ['current', 'days_1_30', 'days_31_60', 'days_61_90', 'days_90_plus'];

    public function __construct(private SalesDocuments $sales, private PurchaseDocuments $purchases, private Accounts $accounts, private Books $books, private SupplierPayments $supplierPayments) {}

    /**
     * @return array{side: string, as_at: string, basis: string, buckets: array<string, int>, total_minor: int, ledger_minor: int, other_postings: list<array{kind: string, label: string, amount_minor: int}>, difference_minor: int, rows: list<Row>}
     */
    public function report(string $companyId, string $side, string $asAt, string $basis): array
    {
        $date = CarbonImmutable::parse($asAt);
        $items = $side === 'debtors' ? $this->debtorItems($companyId, $date->toDateString()) : $this->creditorItems($companyId, $date->toDateString());
        $rows = [];
        $buckets = array_fill_keys(self::BUCKETS, 0);
        foreach ($items as $it) {
            $from = CarbonImmutable::parse($basis === 'invoice' ? $it['date'] : $it['due_on']);
            $days = (int) $from->diffInDays($date, false);
            $bucket = $days <= 0 ? 'current' : ($days <= 30 ? 'days_1_30' : ($days <= 60 ? 'days_31_60' : ($days <= 90 ? 'days_61_90' : 'days_90_plus')));
            $key = $it['contact_id'] ?? 'none:'.$it['name'];
            $rows[$key] ??= ['contact_id' => $it['contact_id'], 'name' => $it['name'], 'total_minor' => 0, 'buckets' => array_fill_keys(self::BUCKETS, 0), 'oldest_days' => 0, 'items' => []];
            $rows[$key]['total_minor'] += $it['owed_minor'];
            $rows[$key]['buckets'][$bucket] += $it['owed_minor'];
            $rows[$key]['oldest_days'] = max($rows[$key]['oldest_days'], $it['owed_minor'] > 0 ? max(0, $days) : 0);
            $rows[$key]['items'][] = ['id' => $it['id'], 'number' => $it['number'], 'kind' => $it['kind'], 'date' => $it['date'], 'due_on' => $it['due_on'], 'total_minor' => $it['total_minor'],
                'owed_minor' => $it['owed_minor'], 'days' => max(0, $days), 'bucket' => $bucket, 'link' => $it['link']];
            $buckets[$bucket] += $it['owed_minor'];
        }
        $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['total_minor'] !== 0));
        usort($rows, static fn (array $a, array $b): int => [$b['buckets']['days_90_plus'] + $b['buckets']['days_61_90'], $b['total_minor']] <=> [$a['buckets']['days_90_plus'] + $a['buckets']['days_61_90'], $a['total_minor']]);
        $total = array_sum($buckets);

        $control = $this->accounts->system($companyId, $side);
        $sign = $side === 'debtors' ? 1 : -1;
        $ledger = $sign * (int) Line::query()->where('account_id', $control->id)->where('date', '<=', $date->toDateString())->sum(DB::raw('debit_minor - credit_minor'));
        $documentKinds = $side === 'debtors' ? ['invoice', 'credit_note', 'payment'] : ['supplier_invoice', 'supplier_payment'];
        $other = Line::query()->join('acc_entries as e', 'e.id', '=', 'acc_lines.entry_id')->where('acc_lines.account_id', $control->id)
            ->where('acc_lines.date', '<=', $date->toDateString())->whereNotIn('e.kind', $documentKinds)
            ->selectRaw('e.kind as kind, sum(acc_lines.debit_minor - acc_lines.credit_minor) as amount')->groupBy('e.kind')->get();
        // Documents from before the books started are carried by the opening balance; only the part that doesn't agree is shown.
        $start = $this->books->get($companyId)->starts_on->toImmutable();
        $carried = $side === 'debtors' && $start->lte($date)
            ? array_sum(array_column($this->sales->receivablesAsAt($companyId, $start->subDay()->toDateString()), 'owed_minor')) : 0;
        $labels = ['opening' => $carried !== 0 ? 'Opening balance that doesn’t agree with invoices from before the books started' : 'Opening balances, not split by '.($side === 'debtors' ? 'customer' : 'supplier'), 'manual' => 'Journals posted straight to '.$control->name,
            'reversal' => 'Reversals of journals', 'bank' => 'Bank lines put straight to '.$control->name];
        $otherPostings = [];
        $hasOpening = false;
        foreach ($other as $o) {
            $amount = $sign * (int) $o->getAttribute('amount');
            if ((string) $o->getAttribute('kind') === 'opening') {
                $hasOpening = true;
                $amount -= $carried;
            }
            if ($amount !== 0) {
                $kind = (string) $o->getAttribute('kind');
                $otherPostings[] = ['kind' => $kind, 'label' => $labels[$kind] ?? 'Other postings to '.$control->name, 'amount_minor' => $amount];
            }
        }

        if (! $hasOpening && $carried !== 0) {
            $otherPostings[] = ['kind' => 'opening', 'label' => 'Invoices from before the books started, with no opening balance', 'amount_minor' => -$carried];
        }

        return ['side' => $side, 'as_at' => $date->toDateString(), 'basis' => $basis, 'buckets' => $buckets, 'total_minor' => $total, 'ledger_minor' => $ledger,
            'other_postings' => $otherPostings, 'difference_minor' => $ledger - $total - array_sum(array_column($otherPostings, 'amount_minor')), 'rows' => $rows];
    }

    /**
     * One customer's or supplier's account from the ledger, with a running balance.
     *
     * @return array{side: string, contact_id: string, from: string, to: string, opening_minor: int, closing_minor: int, lines: list<array{date: string, number: string, kind: string, memo: string, description: string|null, debit_minor: int, credit_minor: int, balance_minor: int, entry_id: string}>}
     */
    public function account(string $companyId, string $side, string $contactId, string $from, string $to): array
    {
        if ($from > $to) {
            throw new ProblemException(422, 'bad-dates', 'Check the dates', 'The start date is after the end date.');
        }
        $control = $this->accounts->system($companyId, $side);
        $type = $side === 'debtors' ? 'client' : 'supplier';
        $sign = $side === 'debtors' ? 1 : -1;
        $base = Line::query()->where('account_id', $control->id)->where('contact_type', $type)->where('contact_id', $contactId);
        $opening = $sign * (int) (clone $base)->where('date', '<', $from)->sum(DB::raw('debit_minor - credit_minor'));
        $rows = (clone $base)->whereBetween('date', [$from, $to])->orderBy('date')->orderBy('entry_id')->orderBy('position')->get();
        $entries = Entry::query()->whereIn('id', $rows->pluck('entry_id')->unique()->values())->get(['id', 'number', 'kind', 'memo'])->keyBy('id');
        $balance = $opening;
        $lines = [];
        foreach ($rows as $r) {
            $balance += $sign * ($r->debit_minor - $r->credit_minor);
            $e = $entries[$r->entry_id] ?? null;
            $lines[] = ['date' => $r->date->toDateString(), 'number' => $e !== null ? $e->number : '', 'kind' => $e !== null ? $e->kind : '', 'memo' => $e !== null ? $e->memo : '',
                'description' => $r->description, 'debit_minor' => $r->debit_minor, 'credit_minor' => $r->credit_minor, 'balance_minor' => $balance, 'entry_id' => $r->entry_id];
        }

        return ['side' => $side, 'contact_id' => $contactId, 'from' => $from, 'to' => $to, 'opening_minor' => $opening, 'closing_minor' => $balance, 'lines' => $lines];
    }

    /** @return list<array{id: string, number: string, kind: string, date: string, due_on: string, total_minor: int, owed_minor: int, contact_id: string|null, name: string, link: string|null}> */
    private function debtorItems(string $companyId, string $asAt): array
    {
        return array_map(static fn (array $d): array => ['id' => $d['id'], 'number' => $d['number'], 'kind' => $d['kind'], 'date' => $d['issued_on'], 'due_on' => $d['due_on'],
            'total_minor' => $d['total_minor'], 'owed_minor' => $d['owed_minor'], 'contact_id' => $d['client_id'], 'name' => $d['client'] ?? 'No client name',
            'link' => '/invoices/'.$d['id']], $this->sales->receivablesAsAt($companyId, $asAt));
    }

    /** @return list<array{id: string, number: string, kind: string, date: string, due_on: string, total_minor: int, owed_minor: int, contact_id: string|null, name: string, link: string|null}> */
    private function creditorItems(string $companyId, string $asAt): array
    {
        $book = $this->books->get($companyId);
        /** @var array<string, int> $paid */
        $paid = BankLine::query()->where('company_id', $companyId)->where('match_type', 'supplier_invoice')->where('status', 'matched')->where('date', '<=', $asAt)
            ->selectRaw('match_ref, -sum(amount_minor) as paid')->groupBy('match_ref')->pluck('paid', 'match_ref')->map(fn ($v): int => (int) $v)->all();
        // Sprint R3: payments marked by hand or from a bank batch in Purchasing (posted to the books as supplier payments).
        foreach ($this->supplierPayments->paidOutsideBank($companyId, $asAt) as $invoiceId => $amount) {
            $paid[$invoiceId] = ($paid[$invoiceId] ?? 0) + $amount;
        }
        $out = [];
        foreach ($this->purchases->confirmedSince($companyId, $book->starts_on->toDateString()) as $doc) {
            if ($doc['invoice_date'] > $asAt) {
                continue;
            }
            $owed = $doc['total_minor'] - ($paid[$doc['id']] ?? 0);
            if ($owed !== 0) {
                $out[] = ['id' => $doc['id'], 'number' => $doc['invoice_number'] ?? 'No number', 'kind' => 'supplier_invoice', 'date' => $doc['invoice_date'],
                    'due_on' => $doc['due_date'] ?? CarbonImmutable::parse($doc['invoice_date'])->addDays(30)->toDateString(), 'total_minor' => $doc['total_minor'], 'owed_minor' => $owed,
                    'contact_id' => $doc['supplier_id'], 'name' => $doc['supplier'] ?? 'No supplier name', 'link' => '/purchases?invoice='.$doc['id']];
            }
        }

        return $out;
    }
}
