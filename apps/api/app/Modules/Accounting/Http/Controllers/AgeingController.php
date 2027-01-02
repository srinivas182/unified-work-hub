<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Ageing;
use App\Modules\Accounting\Services\Books;
use App\Support\Dates\SaDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Customers and suppliers: ageing and accounts (Sprint 34A). */
final readonly class AgeingController
{
    public function __construct(private Ageing $ageing, private Books $books, private AccountingAccess $access) {}

    /** @response array{data: array<string, mixed>} */
    public function report(Request $request, string $side): JsonResponse|Response
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'as_at' => ['nullable', 'date_format:Y-m-d'], 'basis' => ['nullable', Rule::in(['due', 'invoice'])],
            'format' => ['nullable', Rule::in(['json', 'csv'])]]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s books.');
        $this->books->get($company);
        $report = $this->ageing->report($company, $side, (string) ($data['as_at'] ?? SaDate::todayImmutable()->toDateString()), (string) ($data['basis'] ?? 'due'));
        if (($data['format'] ?? 'json') === 'csv') {
            return $this->csv($report);
        }

        return response()->json(['data' => $report]);
    }

    /** @response array{data: array<string, mixed>} */
    public function account(Request $request, string $side, string $contact): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s books.');
        $book = $this->books->get($company);
        $to = (string) ($data['to'] ?? SaDate::todayImmutable()->toDateString());
        $from = (string) ($data['from'] ?? $book->starts_on->toDateString());

        return response()->json(['data' => $this->ageing->account($company, $side, $contact, $from, $to)]);
    }

    /** @param array{side: string, as_at: string, rows: list<array{name: string, total_minor: int, buckets: array<string, int>}>, total_minor: int, buckets: array<string, int>} $report */
    private function csv(array $report): Response
    {
        $cell = static fn (string $v): string => '"'.str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v).'"';
        $money = static fn (int $m): string => number_format($m / 100, 2, '.', '');
        $lines = [implode(',', array_map($cell, [$report['side'] === 'debtors' ? 'Customer' : 'Supplier', 'Not due yet', '1 to 30 days', '31 to 60 days', '61 to 90 days', 'Over 90 days', 'Total']))];
        foreach ([...$report['rows'], ['name' => 'Total', 'buckets' => $report['buckets'], 'total_minor' => $report['total_minor']]] as $r) {
            $lines[] = implode(',', array_map($cell, [$r['name'], ...array_map($money, array_values($r['buckets'])), $money($r['total_minor'])]));
        }

        return response(implode("\r\n", $lines)."\r\n", 200, ['Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.($report['side'] === 'debtors' ? 'customers' : 'suppliers').'-ageing-'.$report['as_at'].'.csv"']);
    }
}
