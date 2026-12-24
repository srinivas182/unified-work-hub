<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Banking\BankFeeds;
use App\Modules\Accounting\Services\Banking\BankStatements;
use App\Modules\Accounting\Services\Banking\Reconciliation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reconciling a month, and bank feeds (Sprint 33C). */
final readonly class BankReconcileController
{
    public function __construct(private Reconciliation $reconciliation, private BankFeeds $feeds, private BankStatements $bank, private AccountingAccess $access) {}

    /** @response array{data: list<array{month: string, label: string, to_match: int, reconciled: bool, signed: bool}>} */
    public function months(string $bankAccount): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::VIEW, $model->company_id, 'You can’t see this company’s books.');

        return response()->json(['data' => $this->reconciliation->months($model)]);
    }

    /** @response array{data: array<string, mixed>} */
    public function month(Request $request, string $bankAccount, string $month): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::VIEW, $model->company_id, 'You can’t see this company’s books.');
        $data = $request->validate(['statement_balance_minor' => ['nullable', 'integer', 'min:-100000000000', 'max:100000000000']]);

        return response()->json(['data' => $this->reconciliation->month($model, $month, isset($data['statement_balance_minor']) ? (int) $data['statement_balance_minor'] : null)]);
    }

    public function signOff(Request $request, string $bankAccount, string $month): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can sign off a month.');
        $data = $request->validate(['statement_balance_minor' => ['nullable', 'integer', 'min:-100000000000', 'max:100000000000'], 'note' => ['nullable', 'string', 'max:200']]);
        $this->reconciliation->signOff($model, $month, isset($data['statement_balance_minor']) ? (int) $data['statement_balance_minor'] : null,
            isset($data['note']) ? (string) $data['note'] : null, (string) $this->access->userId());

        return response()->json(['data' => $this->reconciliation->month($model, $month)], 201);
    }

    public function undo(Request $request, string $bankAccount, string $month): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::REOPEN, $model->company_id, 'Only owners can take back a signed-off month.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:200']]);
        $this->reconciliation->undo($model, $month, (string) $data['reason']);

        return response()->json(['data' => $this->reconciliation->month($model, $month)]);
    }

    /** @response array{data: array{available: bool, feed: array<string, mixed>|null}} */
    public function feed(string $bankAccount): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::VIEW, $model->company_id, 'You can’t see this company’s books.');
        $feed = $this->feeds->feed($model);

        return response()->json(['data' => ['available' => $this->feeds->available($model->company_id), 'feed' => $feed === null ? null : [
            'provider' => $feed->provider, 'status' => $feed->status, 'last_synced_at' => $feed->last_synced_at?->toIso8601String(), 'last_error' => $feed->last_error,
        ]]]);
    }

    public function connect(Request $request, string $bankAccount): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can connect a bank feed.');
        $data = $request->validate(['redirect_uri' => ['required', 'url:https,http', 'max:300']]);
        $redirect = (string) $data['redirect_uri'];
        // Only back to this workspace's own web address.
        if (parse_url($redirect, PHP_URL_HOST) !== $request->getHost() || ! str_ends_with((string) parse_url($redirect, PHP_URL_PATH), '/accounting/bank-feed')) {
            abort(422, 'The return address must be this workspace’s /accounting/bank-feed page.');
        }

        return response()->json(['data' => ['url' => $this->feeds->connectUrl($model, $redirect, (string) $this->access->userId())]]);
    }

    public function complete(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:2000'], 'state' => ['required', 'string', 'size:40']]);
        $result = $this->feeds->complete((string) $data['code'], (string) $data['state'], (string) $this->access->userId());
        $this->access->assert(Permissions::MANAGE, $result['feed']->company_id, 'Only people who manage the books can connect a bank feed.');

        return response()->json(['data' => ['bank_account_id' => $result['feed']->bank_account_id, 'added' => $result['added'], 'auto_matched' => $result['auto_matched']]]);
    }

    public function sync(string $bankAccount): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can fetch transactions.');
        $feed = $this->feeds->feed($model) ?? abort(404, 'This bank account has no feed.');

        return response()->json(['data' => $this->feeds->sync($feed)]);
    }

    public function disconnect(string $bankAccount): JsonResponse
    {
        $model = $this->bank->find($bankAccount);
        $this->access->assert(Permissions::MANAGE, $model->company_id, 'Only people who manage the books can disconnect a bank feed.');
        $feed = $this->feeds->feed($model);
        if ($feed !== null) {
            $this->feeds->disconnect($feed);
        }

        return response()->json(null, 204);
    }
}
