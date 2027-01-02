<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Books;
use App\Modules\Accounting\Services\FinancialStatements;
use App\Support\Dates\SaDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Financial statements (Sprint 35A). */
final readonly class ReportController
{
    public function __construct(private FinancialStatements $statements, private Books $books, private AccountingAccess $access) {}

    /** @response array{data: array<string, mixed>} */
    public function show(Request $request, string $report): JsonResponse|Response
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'compare' => ['sometimes', 'boolean'], 'format' => ['nullable', Rule::in(['json', 'csv'])],
        ]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s books.');
        $book = $this->books->get($company);
        $to = (string) ($data['to'] ?? SaDate::todayImmutable()->toDateString());
        [$yearFrom] = Books::yearOf($book, CarbonImmutable::parse($to));
        $from = (string) ($data['from'] ?? max($yearFrom->toDateString(), $book->starts_on->toDateString()));
        $result = match ($report) {
            'profit-and-loss' => $this->statements->profitAndLoss($company, $from, $to, (bool) ($data['compare'] ?? true)),
            'balance-sheet' => $this->statements->balanceSheet($company, $to),
            default => $this->statements->cashFlow($company, $from, $to),
        };
        if (($data['format'] ?? 'json') === 'csv') {
            return $this->csv($report, $result);
        }

        return response()->json(['data' => $result]);
    }

    /** @param array<string, mixed> $r */
    private function csv(string $report, array $r): Response
    {
        $cell = static fn (string $v): string => '"'.str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v).'"';
        $money = static fn (int $m): string => number_format($m / 100, 2, '.', '');
        $out = [];
        if (isset($r['sections']) && is_array($r['sections'])) {
            foreach ($r['sections'] as $section) {
                $out[] = $cell((string) $section['label']);
                foreach ($section['rows'] as $row) {
                    $out[] = implode(',', [$cell(trim($row['code'].' '.$row['name'])), $money((int) $row['amount_minor'])]);
                }
                $out[] = implode(',', [$cell('Total '.mb_strtolower((string) $section['label'])), $money((int) $section['total_minor'])]);
            }
            if (isset($r['net_profit_minor'])) {
                $out[] = implode(',', [$cell('Net profit'), $money((int) $r['net_profit_minor'])]);
            }
        } else {
            foreach ((array) ($r['lines'] ?? []) as $line) {
                $out[] = implode(',', [$cell((string) $line['label']), $money((int) $line['amount_minor'])]);
            }
            $out[] = implode(',', [$cell('Net change in cash'), $money((int) $r['net_change_minor'])]);
        }

        return response(implode("\r\n", $out)."\r\n", 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$report.'.csv"']);
    }
}
