<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\Mapping;
use App\Modules\Accounting\Models\PostingIssue;
use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Accounts;
use App\Modules\Accounting\Services\AutoPosting;
use App\Modules\Accounting\Services\Books;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Billing\Contracts\SalesDocuments;
use App\Modules\Purchasing\Contracts\PurchaseDocuments;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Where things land, what couldn't post, and posting what's missing (Sprint 32C). */
final readonly class PostingController
{
    /** Which accounts each kind of thing may land in. */
    private const FITS = [
        'item' => ['income' => []],
        'supplier' => ['expense' => [], 'asset' => ['current_asset', 'stock', 'fixed_asset', 'non_current_asset']],
        'payment_method' => ['asset' => ['bank']],
    ];

    public function __construct(
        private AccountingAccess $access,
        private Books $books,
        private Accounts $accounts,
        private AutoPosting $posting,
        private SalesDocuments $sales,
        private PurchaseDocuments $purchases,
        private AuditTrail $audit,
    ) {}

    /** @response array{data: array{items: list<array<string, mixed>>, suppliers: list<array<string, mixed>>, methods: list<array<string, mixed>>, defaults: array<string, string>}} */
    public function mappings(Request $request): JsonResponse
    {
        $company = $this->company($request, Permissions::VIEW);
        $this->books->get($company);
        $map = Mapping::query()->where('company_id', $company)->get()->groupBy('kind')->map(fn ($g) => $g->pluck('account_id', 'ref'));
        $row = static fn (string $kind, string $ref, string $name) => ['ref' => $ref, 'name' => $name, 'account_id' => $map[$kind][$ref] ?? null];
        $default = fn (string $key): string => $this->accounts->system($company, $key)->code.' '.$this->accounts->system($company, $key)->name;

        return response()->json(['data' => [
            'items' => array_map(static fn (array $i): array => $row('item', $i['id'], $i['name']), $this->sales->items($company)),
            'suppliers' => array_map(static fn (array $s): array => $row('supplier', $s['id'], $s['name']), $this->purchases->suppliers($company)),
            'methods' => array_map(static fn (string $m): array => $row('payment_method', $m, AutoPosting::methodLabel($m)), AutoPosting::PAYMENT_METHODS),
            'defaults' => ['item' => $default('sales'), 'supplier' => $default('purchases'), 'payment_method' => $default('bank')],
        ]]);
    }

    public function map(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'], 'kind' => ['required', Rule::in(Mapping::KINDS)], 'ref' => ['required', 'string', 'max:40'],
            'account_id' => ['present', 'nullable', 'uuid'],
        ]);
        $company = (string) $data['company_id'];
        $this->access->assert(Permissions::MANAGE, $company, 'Only people who manage the books can choose where things land.');
        $kind = (string) $data['kind'];
        $ref = (string) $data['ref'];
        if ($kind === 'payment_method' && ! in_array($ref, AutoPosting::PAYMENT_METHODS, true)) {
            throw new ProblemException(422, 'unknown-method', 'Unknown payment method', 'Pick one of the payment methods listed.');
        }
        if ($data['account_id'] === null) {
            Mapping::query()->where('company_id', $company)->where('kind', $kind)->where('ref', $ref)->delete();
        } else {
            $account = $this->accounts->find((string) $data['account_id']);
            $fits = self::FITS[$kind][$account->type] ?? null; // [] means any kind of that type
            if ($account->company_id !== $company || $account->archived_at !== null || $fits === null || ($fits !== [] && ! in_array($account->subtype, $fits, true))) {
                throw new ProblemException(422, 'wrong-account', 'That account doesn’t fit', match ($kind) {
                    'item' => 'Income from an item lands in an income account.',
                    'supplier' => 'A supplier’s invoices land in a cost account, or an asset like equipment or stock.',
                    default => 'Payments land in a bank or cash account.',
                });
            }
            Mapping::query()->updateOrCreate(['company_id' => $company, 'kind' => $kind, 'ref' => $ref], ['account_id' => $account->id]);
        }
        $this->audit->record('accounting.mapping.changed', 'company', $company, $company, ['after' => ['kind' => $kind, 'ref' => $ref, 'account_id' => $data['account_id']]]);

        return $this->mappings($request);
    }

    /** @response array{data: list<array<string, mixed>>} */
    public function issues(Request $request): JsonResponse
    {
        $company = $this->company($request, Permissions::VIEW);

        return response()->json(['data' => array_values(PostingIssue::query()->where('company_id', $company)->whereNull('resolved_at')->latest('updated_at')->limit(100)->get()
            ->map(static fn (PostingIssue $i): array => [
                'id' => $i->id, 'source_type' => $i->source_type, 'source_id' => $i->source_id, 'label' => $i->label, 'problem' => $i->problem,
                'tries' => $i->tries, 'since' => $i->created_at->toIso8601String(),
            ])->all())]);
    }

    /** @response array{data: array{posted: int, issues: int}} */
    public function catchUp(Request $request): JsonResponse
    {
        $company = (string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'];
        $this->access->assert(Permissions::MANAGE, $company, 'Only people who manage the books can do this.');
        $result = $this->posting->catchUp($company);
        $this->audit->record('accounting.posting.caught_up', 'company', $company, $company, ['after' => $result]);

        return response()->json(['data' => $result]);
    }

    private function company(Request $request, string $permission): string
    {
        $company = (string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'];
        $this->access->assert($permission, $company, 'You can’t see this company’s books.');

        return $company;
    }
}
