<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Entry;
use App\Modules\Accounting\Models\Line;
use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Accounting\Services\Ledger;
use App\Modules\Identity\Contracts\People;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Journals: the list, one entry, posting by hand, opening balances and reversals (Sprint 32B). */
final readonly class JournalController
{
    public function __construct(private Ledger $ledger, private Accounts $accounts, private AccountingAccess $access, private People $people) {}

    /** @response array{data: list<array<string, mixed>>, meta: array{next: string|null}} */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'], 'kind' => ['sometimes', 'nullable', 'in:manual,opening,invoice,credit_note,payment,supplier_invoice,payroll,payroll_import,reversal'],
            'from' => ['sometimes', 'nullable', 'date'], 'to' => ['sometimes', 'nullable', 'date'], 'q' => ['sometimes', 'nullable', 'string', 'max:60'],
            'before' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s books.');
        $q = trim((string) ($data['q'] ?? ''));
        $rows = Entry::query()->where('company_id', $company)
            ->when(($data['kind'] ?? null) !== null, fn ($b) => $b->where('kind', $data['kind']))
            ->when(($data['from'] ?? null) !== null, fn ($b) => $b->where('date', '>=', $data['from']))
            ->when(($data['to'] ?? null) !== null, fn ($b) => $b->where('date', '<=', $data['to']))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('memo', 'ilike', '%'.addcslashes($q, '%_\\').'%')->orWhere('number', 'ilike', '%'.addcslashes($q, '%_\\').'%')))
            ->when(($data['before'] ?? null) !== null, fn ($b) => $b->where('number', '<', $data['before']))
            ->orderByDesc('number')->limit(51)->get();
        $more = $rows->count() > 50;
        $rows = $rows->take(50);

        return response()->json(['data' => $rows->map(fn (Entry $e): array => self::summary($e))->values()->all(), 'meta' => ['next' => $more ? $rows->last()?->number : null]]);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $entry): JsonResponse
    {
        $model = $this->find($entry);
        $this->access->assert(Permissions::VIEW, $model->company_id, 'You can’t see this company’s books.');

        return response()->json(['data' => $this->detail($model)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'], 'date' => ['required', 'date'], 'memo' => ['required', 'string', 'min:3', 'max:300'],
            'lines' => ['required', 'array', 'min:2', 'max:200'], 'lines.*.account_id' => ['required', 'uuid'],
            'lines.*.debit_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000000'], 'lines.*.credit_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000000'],
            'lines.*.description' => ['sometimes', 'nullable', 'string', 'max:300'],
            // Sprint 34B: a VAT adjustment counts on the VAT201 when its line carries the VAT code.
            'lines.*.vat_code' => ['sometimes', 'nullable', Rule::in(['input', 'output'])],
        ], ['memo.required' => 'Say what this journal is for, like “Depreciation for November”.']);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::POST, $company, 'Only finance people and owners can post journals.');
        /** @var list<array{account_id: string, debit_minor?: int, credit_minor?: int, description?: string|null, vat_code?: string|null}> $lines */
        $lines = array_values((array) $data['lines']);
        $entry = $this->ledger->post($company, (string) $data['date'], 'manual', trim((string) $data['memo']), $lines, null, $this->access->userId());

        return response()->json(['data' => $this->detail($entry)], 201);
    }

    public function opening(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'], 'balances' => ['present', 'array', 'max:300'],
            'balances.*.account_id' => ['required', 'uuid'], 'balances.*.amount_minor' => ['required', 'integer', 'between:-100000000000,100000000000'],
        ]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::POST, $company, 'Only finance people and owners can set opening balances.');
        $amounts = [];
        foreach ((array) $data['balances'] as $b) {
            $amounts[(string) $b['account_id']] = ($amounts[(string) $b['account_id']] ?? 0) + (int) $b['amount_minor'];
        }
        $entry = $this->ledger->openingBalances($company, $amounts, $this->access->userId(), $this->accounts);

        return response()->json(['data' => $entry === null ? null : $this->detail($entry)]);
    }

    /** @response array{data: array<string, mixed>} */
    public function openingShow(Request $request): JsonResponse
    {
        $company = (string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'];
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s books.');
        $entry = Entry::query()->where('company_id', $company)->where('kind', 'opening')->whereNull('reversed_by_id')->first();

        return response()->json(['data' => $entry === null ? null : $this->detail($entry)]);
    }

    public function reverse(Request $request, string $entry): JsonResponse
    {
        $model = $this->find($entry);
        $this->access->assert(Permissions::POST, $model->company_id, 'Only finance people and owners can reverse journals.');
        if (! in_array($model->kind, Entry::MANUAL_KINDS, true)) {
            throw new ProblemException(409, 'posted-by-platform', 'Change it where it came from', 'This entry came from '.self::kindLabel($model->kind).'. Put it right there (for example with a credit note) and the books follow.');
        }
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']], ['reason.required' => 'Say why, so your accountant knows.']);
        $reversal = $this->ledger->reverse($model, trim((string) $data['reason']), $this->access->userId());

        return response()->json(['data' => $this->detail($reversal)], 201);
    }

    private function find(string $id): Entry
    {
        return Entry::query()->find($id) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That entry isn’t here.');
    }

    public static function kindLabel(string $kind): string
    {
        return match ($kind) {
            'manual' => 'a journal', 'opening' => 'opening balances', 'invoice' => 'an invoice', 'credit_note' => 'a credit note',
            'payment' => 'a payment', 'supplier_invoice' => 'a supplier invoice', 'supplier_payment' => 'a supplier payment', 'payroll' => 'a pay run', 'payroll_import' => 'payroll from elsewhere', 'expense' => 'an expense claim', 'expense_paid' => 'an expense claim paid back', 'reversal' => 'a reversal', default => $kind,
        };
    }

    /** @return array<string, mixed> */
    public static function summary(Entry $e): array
    {
        return [
            'id' => $e->id, 'number' => $e->number, 'date' => $e->date->toDateString(), 'kind' => $e->kind, 'memo' => $e->memo,
            'total_minor' => $e->total_minor, 'source_type' => $e->source_type, 'source_id' => $e->source_id,
            'reversed' => $e->reversed_by_id !== null, 'reverses_id' => $e->reverses_id, 'by_platform' => $e->posted_by === null,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Entry $e): array
    {
        $accounts = Account::query()->whereIn('id', $e->lines->pluck('account_id'))->get()->keyBy('id');
        $by = $e->posted_by !== null ? ($this->people->names([$e->posted_by])[$e->posted_by] ?? null) : null;
        $related = Entry::query()->whereIn('id', array_values(array_filter([$e->reverses_id, $e->reversed_by_id])))->get()->keyBy('id');

        return [
            ...self::summary($e),
            'posted_by' => $by ?? ($e->posted_by === null ? 'The platform' : null),
            'created_at' => $e->created_at->toIso8601String(),
            'reverses' => $e->reverses_id !== null && isset($related[$e->reverses_id]) ? ['id' => $e->reverses_id, 'number' => $related[$e->reverses_id]->number] : null,
            'reversed_by' => $e->reversed_by_id !== null && isset($related[$e->reversed_by_id]) ? ['id' => $e->reversed_by_id, 'number' => $related[$e->reversed_by_id]->number] : null,
            'lines' => $e->lines->map(fn (Line $l): array => [
                'account_id' => $l->account_id, 'account' => isset($accounts[$l->account_id]) ? $accounts[$l->account_id]->code.' '.$accounts[$l->account_id]->name : '',
                'debit_minor' => $l->debit_minor, 'credit_minor' => $l->credit_minor, 'description' => $l->description,
            ])->values()->all(),
        ];
    }
}
