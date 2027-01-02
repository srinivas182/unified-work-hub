<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Book;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use App\Modules\Accounting\Models\VatReturn;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Contracts\SalesDocuments;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use App\Support\Money\Vat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The VAT201 return, from the books (Sprint 34B, ADR-0094).
 *
 * Output: supplies come from issued invoices and credit notes by VAT code
 * (standard, zero, exempt), plus money in put to an account with VAT at the
 * bank; output tax (field 4) is what the books hold on VAT output for the
 * period. Input tax comes from VAT input in the books, split into capital
 * goods (field 14, where the cost went to a fixed asset) and everything else
 * (field 15). Checks show where the invoices and the books differ.
 *
 * Marking a return as submitted keeps its fields and posts one journal that
 * moves the period's VAT output and input to VAT control, leaving what is owed
 * to (or by) SARS there until it's paid.
 *
 * @phpstan-type Fields array{f1: int, f1a: int, f2: int, f2a: int, f3: int, f4: int, f4a: int, f13: int, f14: int, f14a: int, f15: int, f15a: int, f19: int, f20: int}
 */
final readonly class Vat201
{
    public const CATEGORIES = ['A' => 'Every two months, ending January, March, May, July, September and November', 'B' => 'Every two months, ending February, April, June, August, October and December',
        'C' => 'Every month'];

    public function __construct(private SalesDocuments $sales, private Accounts $accounts, private Ledger $ledger, private AuditTrail $audit) {}

    /**
     * The VAT period that ends on or contains a date, for a submission category.
     *
     * @return array{0: string, 1: string}
     */
    public static function period(string $category, string $date): array
    {
        $d = CarbonImmutable::parse($date)->startOfMonth();
        if ($category === 'C') {
            return [$d->toDateString(), $d->endOfMonth()->toDateString()];
        }
        $endsOdd = $category === 'A';
        $end = ($d->month % 2 === 1) === $endsOdd ? $d : $d->addMonth();

        return [$end->subMonth()->startOfMonth()->toDateString(), $end->endOfMonth()->toDateString()];
    }

    public function setCategory(Book $book, string $category): Book
    {
        if (VatReturn::query()->where('company_id', $book->company_id)->exists() && $book->vat_category !== null && $book->vat_category !== $category) {
            throw new ProblemException(409, 'vat-category-fixed', 'Returns are already submitted', 'SARS sets your category. Change it here only if SARS moved you; ask support to help.');
        }
        $before = $book->vat_category;
        $book->update(['vat_category' => $category]);
        if ($before !== $category) {
            $this->audit->record('accounting.vat.category_changed', 'company', $book->company_id, changes: ['before' => ['category' => $before], 'after' => ['category' => $category]], companyId: $book->company_id);
        }

        return $book;
    }

    /**
     * Periods from the books' start to the current one, newest first.
     *
     * @return list<array{from: string, to: string, label: string, submitted: bool, due: string, payable_minor: int|null}>
     */
    public function periods(Book $book): array
    {
        if ($book->vat_category === null) {
            return [];
        }
        $submitted = VatReturn::query()->where('company_id', $book->company_id)->get()->keyBy(fn (VatReturn $r): string => $r->period_to->toDateString());
        $out = [];
        [$from, $to] = self::period($book->vat_category, SaDate::todayImmutable()->toDateString());
        $start = $book->starts_on->toDateString();
        while ($to >= $start) {
            $r = $submitted[$to] ?? null;
            $out[] = ['from' => $from, 'to' => $to, 'label' => self::label($from, $to), 'submitted' => $r !== null,
                'due' => CarbonImmutable::parse($to)->addMonthNoOverflow()->endOfMonth()->toDateString(), 'payable_minor' => $r?->payable_minor];
            [$from, $to] = self::period($book->vat_category, CarbonImmutable::parse($from)->subDay()->toDateString());
        }

        return $out;
    }

    /**
     * The return for a period, worked out from the books, with checks and the documents behind each field.
     *
     * @return array{from: string, to: string, label: string, fields: Fields, checks: list<array{ok: bool, text: string}>, documents: array{output: list<array<string, mixed>>, input: list<array<string, mixed>>}, submitted: array{at: string, by: string, reference: string|null, fields: array<string, int>}|null}
     */
    public function compute(string $companyId, string $from, string $to): array
    {
        $rate = Vat::standardRate();
        $docs = $this->sales->vatSupplies($companyId, $from, $to);
        $f1 = $f2 = $f3 = $docVat = 0;
        $output = [];
        foreach ($docs as $d) {
            $f1 += $d['standard_net_minor'] + $d['standard_vat_minor'];
            $docVat += $d['standard_vat_minor'];
            $f2 += $d['zero_net_minor'];
            $f3 += $d['exempt_net_minor'];
            $output[] = ['type' => $d['kind'], 'number' => $d['number'], 'date' => $d['issued_on'], 'name' => $d['client'], 'gross_minor' => $d['standard_net_minor'] + $d['standard_vat_minor'],
                'vat_minor' => $d['standard_vat_minor'], 'zero_minor' => $d['zero_net_minor'], 'exempt_minor' => $d['exempt_net_minor'], 'link' => '/invoices/'.$d['id']];
        }

        $vatOut = $this->accounts->system($companyId, 'vat_output');
        $vatIn = $this->accounts->system($companyId, 'vat_input');
        $f4 = (int) Line::query()->where('account_id', $vatOut->id)->where('vat_code', 'output')->whereBetween('date', [$from, $to])->sum(DB::raw('credit_minor - debit_minor'));

        // Money in with VAT that isn't from an invoice (a rule or an account at the bank): its gross amount is a supply too.
        $otherOut = Line::query()->join('acc_entries as e', 'e.id', '=', 'acc_lines.entry_id')->where('acc_lines.account_id', $vatOut->id)->where('acc_lines.vat_code', 'output')
            ->whereBetween('acc_lines.date', [$from, $to])->whereNotIn('e.kind', ['invoice', 'credit_note'])
            ->get(['acc_lines.entry_id', 'acc_lines.credit_minor', 'acc_lines.debit_minor', 'e.memo', 'e.number', 'e.date']);
        $bankOutVat = 0;
        foreach ($otherOut as $o) {
            $vat = (int) $o->getAttribute('credit_minor') - (int) $o->getAttribute('debit_minor');
            $gross = intdiv($vat * (10000 + $rate) + intdiv($rate, 2), $rate);
            $f1 += $gross;
            $bankOutVat += $vat;
            $output[] = ['type' => 'bank', 'number' => (string) $o->getAttribute('number'), 'date' => CarbonImmutable::parse((string) $o->getAttribute('date'))->toDateString(),
                'name' => (string) $o->getAttribute('memo'), 'gross_minor' => $gross, 'vat_minor' => $vat, 'zero_minor' => 0, 'exempt_minor' => 0, 'link' => null];
        }

        // Input tax by entry, split by where the cost went.
        $fixed = Account::query()->where('company_id', $companyId)->where('subtype', 'fixed_asset')->pluck('id')->flip()->all();
        $inputLines = Line::query()->where('account_id', $vatIn->id)->where('vat_code', 'input')->whereBetween('date', [$from, $to])->get(['entry_id', 'debit_minor', 'credit_minor']);
        $byEntry = [];
        foreach ($inputLines as $l) {
            $byEntry[$l->entry_id] = ($byEntry[$l->entry_id] ?? 0) + $l->debit_minor - $l->credit_minor;
        }
        $f14 = $f15 = 0;
        $input = [];
        if ($byEntry !== []) {
            $costs = Line::query()->whereIn('entry_id', array_keys($byEntry))->where('account_id', '!=', $vatIn->id)->get(['entry_id', 'account_id', 'debit_minor', 'credit_minor']);
            $entries = Entry::query()->whereIn('id', array_keys($byEntry))->get(['id', 'number', 'kind', 'memo', 'date'])->keyBy('id');
            foreach ($byEntry as $entryId => $vat) {
                $capital = $other = 0;
                foreach ($costs->where('entry_id', $entryId) as $c) {
                    $amount = abs($c->debit_minor - $c->credit_minor);
                    if (isset($fixed[$c->account_id])) {
                        $capital += $amount;
                    } elseif (! in_array($c->account_id, [$this->accounts->system($companyId, 'creditors')->id], true) && $c->debit_minor > 0) {
                        $other += $amount;
                    }
                }
                $capVat = $capital + $other === 0 ? 0 : intdiv($vat * $capital, $capital + $other);
                $f14 += $capVat;
                $f15 += $vat - $capVat;
                $e = $entries[$entryId] ?? null;
                $input[] = ['type' => $e !== null ? $e->kind : '', 'number' => $e !== null ? $e->number : '', 'date' => $e !== null ? $e->date->toDateString() : '', 'name' => $e !== null ? $e->memo : '',
                    'vat_minor' => $vat, 'capital' => $capVat !== 0];
            }
        }

        $f13 = $f4;
        $f19 = $f14 + $f15;
        $fields = ['f1' => $f1, 'f1a' => 0, 'f2' => $f2, 'f2a' => 0, 'f3' => $f3, 'f4' => $f4, 'f4a' => 0, 'f13' => $f13, 'f14' => $f14, 'f14a' => 0, 'f15' => $f15, 'f15a' => 0, 'f19' => $f19, 'f20' => $f13 - $f19];

        $expected = intdiv($f1 * $rate + intdiv(10000 + $rate, 2), 10000 + $rate);
        $checks = [
            ['ok' => abs($expected - $f4) <= max(100, count($output)), 'text' => abs($expected - $f4) <= max(100, count($output))
                ? 'Field 4 is 15/115 of field 1, give or take rounding on each invoice.'
                : 'Field 4 is '.self::rand(abs($expected - $f4)).' away from 15/115 of field 1. Check invoices with VAT that isn’t 15%.'],
            ['ok' => $docVat + $bankOutVat === $f4, 'text' => $docVat + $bankOutVat === $f4
                ? 'The VAT on invoices and credit notes agrees with VAT output in the books.'
                : 'The VAT on invoices and the books are '.self::rand(abs($docVat + $bankOutVat - $f4)).' apart. Look at “Couldn’t post” on Accounting, or journals to VAT output.'],
        ];
        $submitted = VatReturn::query()->where('company_id', $companyId)->where('period_to', $to)->first();

        return ['from' => $from, 'to' => $to, 'label' => self::label($from, $to), 'fields' => $fields, 'checks' => $checks, 'documents' => ['output' => $output, 'input' => $input],
            'submitted' => $submitted === null ? null : ['at' => $submitted->submitted_at->toIso8601String(), 'by' => $submitted->submitted_by, 'reference' => $submitted->reference, 'fields' => $submitted->fields]];
    }

    /** Mark the return as submitted on eFiling: keep the fields, and move the period's VAT to VAT control. */
    public function submit(Book $book, string $from, string $to, ?string $reference, string $userId): VatReturn
    {
        if ($book->vat_category === null || self::period($book->vat_category, $to) !== [$from, $to]) {
            throw new ProblemException(422, 'not-a-period', 'Pick a VAT period', 'Choose one of your VAT periods.');
        }
        if (CarbonImmutable::parse($to)->gte(SaDate::todayImmutable())) {
            throw new ProblemException(422, 'period-not-over', 'The period isn’t over yet', 'You can submit after '.CarbonImmutable::parse($to)->format('j F Y').'.');
        }
        if (VatReturn::query()->where('company_id', $book->company_id)->where('period_to', $to)->exists()) {
            throw new ProblemException(409, 'already-submitted', 'Already submitted', self::label($from, $to).' is already marked as submitted.');
        }
        $r = $this->compute($book->company_id, $from, $to);
        $f = $r['fields'];

        return DB::transaction(function () use ($book, $from, $to, $reference, $userId, $f): VatReturn {
            $return = VatReturn::query()->create(['company_id' => $book->company_id, 'period_from' => $from, 'period_to' => $to, 'fields' => $f, 'payable_minor' => $f['f20'],
                'reference' => $reference, 'submitted_by' => $userId, 'submitted_at' => Carbon::now()]);
            $lines = [];
            if ($f['f13'] !== 0) {
                $lines[] = ['account_id' => $this->accounts->system($book->company_id, 'vat_output')->id, ...($f['f13'] > 0 ? ['debit_minor' => $f['f13']] : ['credit_minor' => -$f['f13']])];
            }
            if ($f['f19'] !== 0) {
                $lines[] = ['account_id' => $this->accounts->system($book->company_id, 'vat_input')->id, ...($f['f19'] > 0 ? ['credit_minor' => $f['f19']] : ['debit_minor' => -$f['f19']])];
            }
            if ($f['f20'] !== 0) {
                $lines[] = ['account_id' => $this->accounts->system($book->company_id, 'vat_control')->id, ...($f['f20'] > 0 ? ['credit_minor' => $f['f20']] : ['debit_minor' => -$f['f20']])];
            }
            if ($lines !== []) {
                $entry = $this->ledger->post($book->company_id, $to, 'vat_return', 'VAT201 '.self::label($from, $to).($reference !== null ? ' · '.$reference : ''), $lines, ['type' => 'vat_return', 'id' => $return->id], $userId);
                $return->update(['entry_id' => $entry->id]);
            }
            $this->audit->record('accounting.vat_return.submitted', 'vat_return', $return->id, changes: ['after' => ['period' => $to, 'payable_minor' => $f['f20']]], companyId: $book->company_id);

            return $return;
        });
    }

    /** Take a submitted mark back (the return was wrong and you'll file a correction), with a reason. */
    public function undo(Book $book, string $to, string $reason, string $userId): void
    {
        $return = VatReturn::query()->where('company_id', $book->company_id)->where('period_to', $to)->first() ?? throw new ProblemException(404, 'not-found', 'Not found', 'That period isn’t marked as submitted.');
        DB::transaction(function () use ($return, $reason, $userId, $book): void {
            $entry = $return->entry_id !== null ? Entry::query()->find($return->entry_id) : null;
            if ($entry !== null && $entry->reversed_by_id === null) {
                $this->ledger->reverse($entry, 'VAT return taken back: '.$reason, $userId);
            }
            $this->audit->record('accounting.vat_return.reopened', 'vat_return', $return->id, changes: ['before' => ['period' => $return->period_to->toDateString()], 'after' => ['reason' => $reason]], companyId: $book->company_id);
            $return->delete();
        });
    }

    public static function label(string $from, string $to): string
    {
        $a = CarbonImmutable::parse($from);
        $b = CarbonImmutable::parse($to);

        return $a->isSameMonth($b) ? $b->format('F Y') : $a->format('F').($a->year !== $b->year ? ' '.$a->year : '').' – '.$b->format('F Y');
    }

    private static function rand(int $minor): string
    {
        return 'R '.number_format($minor / 100, 2, '.', ' ');
    }
}
