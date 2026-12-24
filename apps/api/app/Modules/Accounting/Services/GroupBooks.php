<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Book;
use App\Modules\Accounting\Permissions;
use App\Modules\Organisation\Contracts\Organisations;

/**
 * The group's books side by side (Sprint 32D): each company's position from
 * its own trial balance, and the loans between companies checked against each
 * other, ready for consolidation in Sprint 35.
 */
final readonly class GroupBooks
{
    public function __construct(private Ledger $ledger, private AccountingAccess $access, private Organisations $organisations) {}

    /**
     * @return array{as_at: string, companies: list<array<string, mixed>>, between: array{owed_to: int, owed_by: int, difference: int}}
     */
    public function summary(string $asAt): array
    {
        $names = $this->organisations->companyNames();
        $allowed = $this->access->companies(Permissions::VIEW);
        $books = Book::query()->whereIn('company_id', $allowed)->get()->keyBy('company_id');
        $companies = [];
        $owedTo = 0;
        $owedBy = 0;
        foreach ($allowed as $companyId) {
            $book = $books[$companyId] ?? null;
            if ($book === null) {
                $companies[] = ['company_id' => $companyId, 'name' => $names[$companyId] ?? '', 'books' => false];

                continue;
            }
            $tb = $this->ledger->trialBalance($companyId, $asAt);
            $sum = ['asset' => 0, 'liability' => 0, 'equity' => 0, 'income' => 0, 'expense' => 0];
            $to = 0;
            $by = 0;
            foreach ($tb['rows'] as $r) {
                $net = $r['debit'] - $r['credit']; // debit-positive
                $sum[$r['account']->type] += in_array($r['account']->type, ['asset', 'expense'], true) ? $net : -$net;
                if ($r['account']->intercompany) {
                    if ($r['account']->type === 'asset') {
                        $to += $net;
                    } else {
                        $by += -$net;
                    }
                }
            }
            $owedTo += $to;
            $owedBy += $by;
            $companies[] = [
                'company_id' => $companyId, 'name' => $names[$companyId] ?? '', 'books' => true, 'year_from' => $tb['year_from'],
                'balanced' => $tb['debit'] === $tb['credit'], 'lock_date' => $book->lock_date?->toDateString(),
                'assets_minor' => $sum['asset'], 'liabilities_minor' => $sum['liability'], 'equity_minor' => $sum['equity'],
                'income_minor' => $sum['income'], 'costs_minor' => $sum['expense'], 'profit_minor' => $sum['income'] - $sum['expense'],
                'owed_by_group_minor' => $to, 'owes_group_minor' => $by,
            ];
        }
        usort($companies, static fn (array $a, array $b): int => strcmp((string) $a['name'], (string) $b['name']));

        return ['as_at' => $asAt, 'companies' => $companies, 'between' => ['owed_to' => $owedTo, 'owed_by' => $owedBy, 'difference' => $owedTo - $owedBy]];
    }
}
