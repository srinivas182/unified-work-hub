<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankImport;
use App\Modules\Accounting\Models\BankLine;
use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Accounting\Services\Banking\BankStatements;
use App\Modules\Accounting\Services\Banking\Matcher;
use App\Modules\Accounting\Services\Books;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** Bank accounts and statement import (Sprint 33A). */
final readonly class BankController
{
    public function __construct(private BankStatements $bank, private Books $books, private Accounts $accounts, private AccountingAccess $access, private Matcher $matcher) {}

    /** @response array{data: list<array<string, mixed>>} */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::VIEW, $company, 'You can’t see this company’s books.');

        return response()->json(['data' => array_map(fn (BankAccount $b): array => $this->present($b, true), $this->bank->accounts($company))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'bank' => ['required', Rule::in(array_keys(BankAccount::BANKS))],
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'number_last4' => ['nullable', 'digits:4'],
            'account_id' => ['nullable', 'uuid'],
        ]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::MANAGE, $company, 'Only people who manage the books can add bank accounts.');
        $this->books->get($company);
        $account = $this->bank->add($company, (string) $data['bank'], (string) $data['name'], isset($data['number_last4']) ? (string) $data['number_last4'] : null,
            isset($data['account_id']) ? (string) $data['account_id'] : null);

        return response()->json(['data' => $this->present($account, true)], 201);
    }

    public function update(Request $request, string $bankAccount): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can change bank accounts.');
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'number_last4' => ['nullable', 'digits:4']]);

        return response()->json(['data' => $this->present($this->bank->rename($model, (string) $data['name'], isset($data['number_last4']) ? (string) $data['number_last4'] : null), true)]);
    }

    /** Read a statement and show what would come in, without saving anything. */
    public function preview(Request $request, string $bankAccount): JsonResponse
    {
        [$model, $file, $mapping] = $this->upload($request, $bankAccount);
        $preview = $this->bank->preview($model, (string) $file->get(), $mapping);
        $preview['lines'] = array_slice($preview['lines'], 0, 200);

        return response()->json(['data' => [...$preview, 'shown' => count($preview['lines'])]]);
    }

    public function import(Request $request, string $bankAccount): JsonResponse
    {
        [$model, $file, $mapping] = $this->upload($request, $bankAccount);
        $import = $this->bank->import($model, (string) $file->get(), $file->getClientOriginalName(), $mapping, $this->access->userId());
        // Amounts already in the books and rules set to match by themselves are matched straight away.
        $auto = $this->matcher->autoMatch($model, array_values(BankLine::query()->where('import_id', $import->id)->where('status', 'new')->orderBy('date')->get()->all()));

        return response()->json(['data' => [...self::presentImport($import), 'auto_matched' => $auto]], 201);
    }

    /** @response array{data: list<array<string, mixed>>, meta: array{total: int, sure: int}} */
    public function lines(Request $request, string $bankAccount): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::VIEW, $model->company_id, 'You can’t see this company’s books.');
        $data = $request->validate(['status' => ['nullable', Rule::in(['new', 'matched', 'ignored'])], 'search' => ['nullable', 'string', 'max:80'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'], 'offset' => ['sometimes', 'integer', 'min:0']]);
        $result = $this->bank->lines($model, isset($data['status']) ? (string) $data['status'] : null, isset($data['search']) ? (string) $data['search'] : null,
            (int) ($data['limit'] ?? 50), (int) ($data['offset'] ?? 0));

        // Each open line comes with its best suggestion; the count of sure ones drives "Match the sure ones".
        $suggestions = $this->matcher->suggest($model, $result['lines']);
        $open = array_values(BankLine::query()->where('bank_account_id', $model->id)->where('status', 'new')->orderBy('date')->limit(500)->get()->all());
        $sure = count(array_filter($this->matcher->suggest($model, $open), static fn (array $s): bool => ($s[0]['sure'] ?? false) === true));

        return response()->json([
            'data' => array_map(static fn (BankLine $l): array => [...self::presentLine($l), 'best' => $suggestions[$l->id][0] ?? null], $result['lines']),
            'meta' => ['total' => $result['total'], 'sure' => $sure],
        ]);
    }

    /** @response array{data: list<array<string, mixed>>} */
    public function imports(string $bankAccount): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::VIEW, $model->company_id, 'You can’t see this company’s books.');

        return response()->json(['data' => array_map(self::presentImport(...), $this->bank->imports($model))]);
    }

    public function undoImport(string $import): JsonResponse
    {
        $model = $this->bank->findImport($import);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can remove statements.');

        return response()->json(['data' => ['removed' => $this->bank->undoImport($model)]]);
    }

    public function ignore(Request $request, string $line): JsonResponse
    {
        $model = $this->bank->findLine($line);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can change bank lines.');
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);

        return response()->json(['data' => self::presentLine($this->bank->ignore($model, isset($data['note']) ? (string) $data['note'] : null, $this->access->userId()))]);
    }

    public function restore(string $line): JsonResponse
    {
        $model = $this->bank->findLine($line);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can change bank lines.');

        return response()->json(['data' => self::presentLine($this->bank->restore($model))]);
    }

    /** @return array{0: BankAccount, 1: UploadedFile, 2: array{date: int|null, description: int|null, reference: int|null, amount: int|null, money_in: int|null, money_out: int|null, fee: int|null, balance: int|null}|null} */
    private function upload(Request $request, string $bankAccount): array
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can bring in statements.');
        $fields = ['date', 'description', 'reference', 'amount', 'money_in', 'money_out', 'fee', 'balance'];
        $rules = ['file' => ['required', 'file', 'max:5120', 'extensions:csv,ofx,qfx,txt'], 'mapping' => ['sometimes', 'array']];
        foreach ($fields as $f) {
            $rules["mapping.{$f}"] = ['nullable', 'integer', 'min:0', 'max:60'];
        }
        $data = $request->validate($rules);
        /** @var UploadedFile $file */
        $file = $data['file'];
        $mapping = null;
        if (isset($data['mapping']) && is_array($data['mapping'])) {
            $mapping = [];
            foreach ($fields as $f) {
                $mapping[$f] = isset($data['mapping'][$f]) ? (int) $data['mapping'][$f] : null;
            }
        }

        return [$model, $file, $mapping];
    }

    /** @return array<string, mixed> */
    private function present(BankAccount $b, bool $withSummary): array
    {
        $account = $this->accounts->find($b->account_id);

        return ['id' => $b->id, 'company_id' => $b->company_id, 'bank' => $b->bank, 'bank_label' => BankAccount::BANKS[$b->bank] ?? 'Other bank', 'name' => $b->name,
            'number_last4' => $b->number_last4, 'account' => ['id' => $account->id, 'code' => $account->code, 'name' => $account->name],
            'summary' => $withSummary ? $this->bank->summary($b) : null];
    }

    /** @return array<string, mixed> */
    private static function presentLine(BankLine $l): array
    {
        return ['id' => $l->id, 'date' => $l->date->toDateString(), 'description' => $l->description, 'reference' => $l->reference, 'amount_minor' => $l->amount_minor,
            'balance_minor' => $l->balance_minor, 'status' => $l->status, 'entry_id' => $l->entry_id, 'note' => $l->note, 'match_type' => $l->match_type];
    }

    /** @return array<string, mixed> */
    private static function presentImport(BankImport $i): array
    {
        return ['id' => $i->id, 'source' => $i->source, 'file_name' => $i->file_name, 'added' => $i->added, 'duplicates' => $i->duplicates,
            'date_from' => $i->date_from?->toDateString(), 'date_to' => $i->date_to?->toDateString(), 'created_at' => $i->created_at->toIso8601String()];
    }
}
