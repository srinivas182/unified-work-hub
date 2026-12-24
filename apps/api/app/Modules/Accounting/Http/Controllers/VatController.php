<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Books;
use App\Modules\Accounting\Services\Vat201;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** VAT201 returns from the books (Sprint 34B). */
final readonly class VatController
{
    public function __construct(private Vat201 $vat, private Books $books, private AccountingAccess $access) {}

    /** @response array{data: array{category: string|null, categories: array<string, string>, periods: list<array<string, mixed>>}} */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s books.');
        $book = $this->books->get($company);

        return response()->json(['data' => ['category' => $book->vat_category, 'categories' => Vat201::CATEGORIES, 'periods' => $this->vat->periods($book)]]);
    }

    public function category(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'category' => ['required', Rule::in(array_keys(Vat201::CATEGORIES))]]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::MANAGE, $company, 'Only people who manage the books can set the VAT period.');
        $book = $this->vat->setCategory($this->books->get($company), (string) $data['category']);

        return response()->json(['data' => ['category' => $book->vat_category, 'categories' => Vat201::CATEGORIES, 'periods' => $this->vat->periods($book)]]);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(Request $request, string $to): JsonResponse|Response
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'format' => ['nullable', Rule::in(['json', 'csv'])]]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s books.');
        $book = $this->books->get($company);
        [$from, $end] = $this->periodOf($book->vat_category, $to);
        $r = $this->vat->compute($company, $from, $end);
        if (($data['format'] ?? 'json') === 'csv') {
            $names = ['f1' => '1 Standard rate (excluding capital goods), incl. VAT', 'f1a' => '1A Standard rate (capital goods), incl. VAT', 'f2' => '2 Zero rate (excluding exports)',
                'f2a' => '2A Zero rate (exports)', 'f3' => '3 Exempt and non-supplies', 'f4' => '4 Output tax on field 1', 'f4a' => '4A Output tax on field 1A', 'f13' => '13 Total output tax',
                'f14' => '14 Capital goods supplied to you (input tax)', 'f14a' => '14A Capital goods imported', 'f15' => '15 Other goods and services (input tax)', 'f15a' => '15A Other goods imported',
                'f19' => '19 Total input tax', 'f20' => '20 VAT payable (refundable if negative)'];
            $rows = ['"Field","Amount"'];
            foreach ($r['fields'] as $k => $v) {
                $rows[] = '"'.$names[$k].'","'.number_format($v / 100, 2, '.', '').'"';
            }

            return response(implode("\r\n", $rows)."\r\n", 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="vat201-'.$end.'.csv"']);
        }

        return response()->json(['data' => $r]);
    }

    public function submit(Request $request, string $to): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'reference' => ['nullable', 'string', 'max:60']]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::POST, $company, 'Only finance people and owners can mark a VAT return as submitted.');
        $book = $this->books->get($company);
        [$from, $end] = $this->periodOf($book->vat_category, $to);
        $this->vat->submit($book, $from, $end, isset($data['reference']) ? (string) $data['reference'] : null, (string) $this->access->userId());

        return response()->json(['data' => $this->vat->compute($company, $from, $end)], 201);
    }

    public function undo(Request $request, string $to): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'min:5', 'max:200']]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::REOPEN, $company, 'Only owners can take back a submitted VAT return.');
        $book = $this->books->get($company);
        [$from, $end] = $this->periodOf($book->vat_category, $to);
        $this->vat->undo($book, $end, (string) $data['reason'], (string) $this->access->userId());

        return response()->json(['data' => $this->vat->compute($company, $from, $end)]);
    }

    /** @return array{0: string, 1: string} */
    private function periodOf(?string $category, string $to): array
    {
        if ($category === null) {
            abort(409, 'Choose how often you submit VAT first.');
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $to) ?: abort(422, 'Dates look like 2026-10-31.');

        /** @var array{0: string, 1: string} */
        return Vat201::period($category, $date->toDateString());
    }
}
