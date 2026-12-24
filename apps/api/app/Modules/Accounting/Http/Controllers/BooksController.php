<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Charts\ChartTemplates;
use App\Modules\Accounting\Models\Book;
use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\AutoPosting;
use App\Modules\Accounting\Services\Books;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Setting up a company's books, its financial year and closing months (Sprint 32A). */
final readonly class BooksController
{
    public function __construct(private Books $books, private AccountingAccess $access, private AutoPosting $posting) {}

    /**
     * The company's books (null before set-up), the industries to start from, and the year's months.
     *
     * @response array{data: array{books: array<string, mixed>|null, industries: list<array{key: string, name: string, blurb: string}>, years: list<array<string, mixed>>, can_manage: bool, can_reopen: bool}}
     */
    public function show(Request $request): JsonResponse
    {
        $company = $this->company($request, Permissions::VIEW);
        $book = $this->books->find($company);

        return response()->json(['data' => [
            'books' => $book === null ? null : self::present($book),
            'industries' => array_map(static fn (string $k, array $v): array => ['key' => $k, ...$v], array_keys(ChartTemplates::INDUSTRIES), ChartTemplates::INDUSTRIES),
            'years' => $book === null ? [] : $this->books->years($book),
            'can_manage' => $this->access->can(Permissions::MANAGE, $company),
            'can_reopen' => $this->access->can(Permissions::REOPEN, $company),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'industry' => ['required', 'string', 'in:'.implode(',', array_keys(ChartTemplates::INDUSTRIES))],
            'year_end_month' => ['required', 'integer', 'between:1,12'],
            'starts_on' => ['required', 'date', 'after:2000-01-01', 'before:+1 year'],
        ]);
        $this->access->assert(Permissions::MANAGE, (string) $data['company_id'], 'Only people who manage the books can set them up.');
        $book = $this->books->setUp((string) $data['company_id'], (string) $data['industry'], (int) $data['year_end_month'], (string) $data['starts_on'], $this->access->userId());
        $caught = $this->posting->catchUp($book->company_id); // invoices, payments and supplier invoices since the start date

        return response()->json(['data' => [...self::present($book), 'posted' => $caught['posted'], 'issues' => $caught['issues']]], 201);
    }

    public function close(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'through' => ['required', 'date']]);
        $this->access->assert(Permissions::MANAGE, (string) $data['company_id'], 'Only people who manage the books can close months.');
        $book = $this->books->close($this->books->get((string) $data['company_id']), (string) $data['through']);

        return response()->json(['data' => ['books' => self::present($book), 'years' => $this->books->years($book)]]);
    }

    public function reopen(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'through' => ['nullable', 'date'], 'reason' => ['required', 'string', 'min:10', 'max:500']], [
            'reason.required' => 'Say why the month must be reopened; your accountant will see it in the audit log.',
            'reason.min' => 'Say a little more; your accountant will see it in the audit log.',
        ]);
        $this->access->assert(Permissions::REOPEN, (string) $data['company_id'], 'Only an owner can reopen closed months.');
        $book = $this->books->reopen($this->books->get((string) $data['company_id']), isset($data['through']) ? (string) $data['through'] : null, trim((string) $data['reason']));

        return response()->json(['data' => ['books' => self::present($book), 'years' => $this->books->years($book)]]);
    }

    private function company(Request $request, string $permission): string
    {
        $company = (string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'];
        $this->access->assert($permission, $company, 'You can’t see this company’s books.');

        return $company;
    }

    /** @return array<string, mixed> */
    public static function present(Book $book): array
    {
        return [
            'company_id' => $book->company_id,
            'industry' => $book->template,
            'industry_name' => ChartTemplates::INDUSTRIES[$book->template]['name'] ?? $book->template,
            'year_end_month' => $book->year_end_month,
            'currency' => $book->currency,
            'starts_on' => $book->starts_on->toDateString(),
            'lock_date' => $book->lock_date?->toDateString(),
        ];
    }
}
