<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\Budget;
use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Books;
use App\Modules\Accounting\Services\Budgets;
use App\Support\Dates\SaDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Budgets against actuals (Sprint 35B). */
final readonly class BudgetController
{
    public function __construct(private Budgets $budgets, private Books $books, private AccountingAccess $access) {}

    /** @response array{data: list<array{id: string, name: string, year_from: string}>} */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s books.');

        return response()->json(['data' => array_map(static fn (Budget $b): array => ['id' => $b->id, 'name' => $b->name, 'year_from' => $b->year_from->toDateString()], $this->budgets->list($company))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'date' => ['nullable', 'date_format:Y-m-d'], 'start' => ['required', Rule::in(['last_year', 'empty'])],
            'percent' => ['sometimes', 'integer', 'between:-90,500']]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::MANAGE, $company, 'Only people who manage the books can make budgets.');
        $budget = $this->budgets->create($this->books->get($company), (string) ($data['date'] ?? SaDate::todayImmutable()->toDateString()), (string) $data['start'], (int) ($data['percent'] ?? 0), $this->access->userId());

        return response()->json(['data' => $this->budgets->grid($budget)], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $budget): JsonResponse
    {
        $model = $this->budgets->find($budget);
        $this->access->assert(Permissions::VIEW, $model->company_id, 'You can’t see this company’s books.');

        return response()->json(['data' => $this->budgets->grid($model)]);
    }

    public function setRow(Request $request, string $budget): JsonResponse
    {
        $model = $this->budgets->find($budget);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can change budgets.');
        $data = $request->validate(['account_id' => ['required', 'uuid'], 'amounts' => ['nullable', 'array', 'size:12', 'required_without:year_total'], 'amounts.*' => ['integer', 'between:-100000000000,100000000000'],
            'year_total' => ['nullable', 'integer', 'between:-100000000000,100000000000', 'required_without:amounts']]);
        /** @var list<int>|null $amounts */
        $amounts = isset($data['amounts']) ? array_values(array_map('intval', (array) $data['amounts'])) : null;
        $this->budgets->setRow($model, (string) $data['account_id'], $amounts, isset($data['year_total']) ? (int) $data['year_total'] : null);

        return response()->json(['data' => $this->budgets->grid($model)]);
    }

    public function destroy(string $budget): JsonResponse
    {
        $model = $this->budgets->find($budget);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can remove budgets.');
        $this->budgets->delete($model);

        return response()->json(null, 204);
    }

    /** @response array{data: array<string, mixed>} */
    public function compare(Request $request, string $budget): JsonResponse
    {
        $model = $this->budgets->find($budget);
        $this->access->assert(Permissions::VIEW, $model->company_id, 'You can’t see this company’s books.');
        $data = $request->validate(['from_month' => ['sometimes', 'integer', 'between:1,12'], 'to_month' => ['sometimes', 'integer', 'between:1,12', 'gte:from_month']]);

        return response()->json(['data' => $this->budgets->compare($model, (int) ($data['from_month'] ?? 1), (int) ($data['to_month'] ?? 12))]);
    }
}
