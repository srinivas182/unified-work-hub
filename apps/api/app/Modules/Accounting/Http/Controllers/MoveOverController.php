<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\SyncConnection;
use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Sync\AccountingSync;
use App\Modules\Accounting\Services\Sync\MoveOver;
use App\Modules\Audit\Contracts\AuditTrail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** Moving over from Xero, Sage or QuickBooks, and the side-by-side check (Sprint 36C, ADR-0101). */
final readonly class MoveOverController
{
    public function __construct(private MoveOver $moveOver, private AccountingSync $sync, private AccountingAccess $access, private AuditTrail $audit) {}

    public function customers(Request $request): JsonResponse
    {
        $c = $this->connection($request, Permissions::MANAGE);
        $result = $this->moveOver->customers($c);
        $this->audit->record('accounting.move_over.customers', 'company', $c->company_id, changes: ['after' => ['provider' => $c->provider, 'brought' => $result['brought']]], companyId: $c->company_id);

        return response()->json(['data' => $result]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $c = $this->connection($request, Permissions::MANAGE);
        $result = $this->moveOver->unpaidInvoices($c);
        $this->audit->record('accounting.move_over.invoices', 'company', $c->company_id, changes: ['after' => ['provider' => $c->provider, ...$result]], companyId: $c->company_id);

        return response()->json(['data' => $result]);
    }

    public function openingFromConnection(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->moveOver->openingFromConnection($this->connection($request, Permissions::POST))]);
    }

    public function openingFromFile(Request $request): JsonResponse
    {
        $company = $this->company($request, Permissions::POST);
        $request->validate(['file' => ['required', 'file', 'max:2048', 'mimes:csv,txt']]);
        /** @var UploadedFile $file */
        $file = $request->file('file');

        return response()->json(['data' => $this->moveOver->openingFromFile($company, (string) $file->get())]);
    }

    public function applyOpening(Request $request): JsonResponse
    {
        $company = $this->company($request, Permissions::POST);
        $data = $request->validate(['rows' => ['required', 'array', 'min:1', 'max:500'], 'rows.*.account_id' => ['required', 'uuid'],
            'rows.*.amount_minor' => ['required', 'integer', 'between:-100000000000,100000000000']]);
        $rows = array_map(static fn (array $r): array => ['account_id' => (string) $r['account_id'], 'amount_minor' => (int) $r['amount_minor']], array_values((array) $data['rows']));
        $entry = $this->moveOver->applyOpening($company, $rows, (string) $this->access->userId());

        return response()->json(['data' => ['entry_id' => $entry?->id]]);
    }

    public function compare(Request $request): JsonResponse
    {
        $c = $this->connection($request, Permissions::VIEW);
        $month = (string) $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];

        return response()->json(['data' => $this->moveOver->compare($c, $month)]);
    }

    private function company(Request $request, string $permission): string
    {
        $company = (string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'];
        $this->access->assert($permission, $company, match ($permission) {
            Permissions::VIEW => 'You can’t see this company’s books.',
            Permissions::POST => 'Only finance people and owners can set opening balances.',
            default => 'Only people who manage the books can bring things over.',
        });

        return $company;
    }

    private function connection(Request $request, string $permission): SyncConnection
    {
        return $this->sync->connection($this->company($request, $permission)) ?? abort(404, 'Connect Xero, Sage or QuickBooks first.');
    }
}
