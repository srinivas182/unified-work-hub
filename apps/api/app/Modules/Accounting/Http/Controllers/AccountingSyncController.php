<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\SyncConnection;
use App\Modules\Accounting\Models\SyncIssue;
use App\Modules\Accounting\Permissions;
use App\Modules\Accounting\Services\AccountingAccess;
use App\Modules\Accounting\Services\Sync\AccountingSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Two-way sync with Xero, Sage or QuickBooks (Sprint 36A, ADR-0099). */
final readonly class AccountingSyncController
{
    public function __construct(private AccountingSync $sync, private AccountingAccess $access) {}

    public function show(Request $request): JsonResponse
    {
        $company = $this->company($request, Permissions::VIEW);

        return response()->json(['data' => $this->sync->status($company)]);
    }

    public function connect(Request $request): JsonResponse
    {
        $company = $this->company($request, Permissions::MANAGE);
        $data = $request->validate(['provider' => ['required', 'string', 'max:20'], 'redirect_uri' => ['required', 'url:https,http', 'max:300']]);
        $redirect = (string) $data['redirect_uri'];
        // Only back to this workspace's own web address.
        if (parse_url($redirect, PHP_URL_HOST) !== $request->getHost() || ! str_ends_with((string) parse_url($redirect, PHP_URL_PATH), '/accounting/sync-return')) {
            abort(422, 'The return address must be this workspace’s /accounting/sync-return page.');
        }

        return response()->json(['data' => ['url' => $this->sync->connectUrl($company, (string) $data['provider'], $redirect, (string) $this->access->userId())]]);
    }

    public function complete(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:2000'], 'state' => ['required', 'string', 'size:40'], 'realm_id' => ['nullable', 'string', 'max:40', 'regex:/^\d+$/']]);
        $result = $this->sync->complete((string) $data['code'], (string) $data['state'], (string) $this->access->userId(), isset($data['realm_id']) ? (string) $data['realm_id'] : null);
        $this->access->assert(Permissions::MANAGE, $result['connection']->company_id, 'Only people who manage the books can connect accounting software.');

        return response()->json(['data' => ['company_id' => $result['connection']->company_id, 'status' => $result['connection']->status, 'organisations' => $result['organisations']]]);
    }

    /** Sage (South Africa): connect with a Sage user's email address and password. */
    public function login(Request $request): JsonResponse
    {
        $company = $this->company($request, Permissions::MANAGE);
        $data = $request->validate(['provider' => ['required', 'string', 'max:20'], 'username' => ['required', 'string', 'max:200'], 'password' => ['required', 'string', 'max:200']]);
        $result = $this->sync->login($company, (string) $data['provider'], (string) $data['username'], (string) $data['password'], (string) $this->access->userId());

        return response()->json(['data' => ['company_id' => $company, 'status' => $result['connection']->status, 'organisations' => $result['organisations']]]);
    }

    public function organisations(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->sync->organisations($this->connection($request))]);
    }

    public function choose(Request $request): JsonResponse
    {
        $connection = $this->connection($request);
        $data = $request->validate(['organisation_id' => ['required', 'string', 'max:100']]);
        $this->sync->choose($connection, (string) $data['organisation_id']);

        return response()->json(['data' => $this->sync->status($connection->company_id)]);
    }

    public function accounts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->sync->accounts($this->connection($request))]);
    }

    public function configure(Request $request): JsonResponse
    {
        $connection = $this->connection($request);
        $data = $request->validate([
            'start_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01'],
            'send' => ['required', 'boolean'], 'bring' => ['required', 'boolean'],
            'sales_account' => ['nullable', 'string', 'max:100'], 'bank_account' => ['nullable', 'string', 'max:100'], 'bank_account_name' => ['nullable', 'string', 'max:200'],
        ]);
        if (! $data['send'] && ! $data['bring']) {
            abort(422, 'Choose at least one way to sync.');
        }
        $this->sync->configure($connection, [
            'start_on' => (string) $data['start_on'], 'send' => (bool) $data['send'], 'bring' => (bool) $data['bring'],
            'sales_account' => isset($data['sales_account']) ? (string) $data['sales_account'] : null, 'bank_account' => isset($data['bank_account']) ? (string) $data['bank_account'] : null,
            'bank_account_name' => isset($data['bank_account_name']) ? (string) $data['bank_account_name'] : null,
        ]);

        return response()->json(['data' => $this->sync->status($connection->company_id)]);
    }

    public function run(Request $request): JsonResponse
    {
        $connection = $this->connection($request);
        $result = $this->sync->run($connection);

        return response()->json(['data' => ['result' => $result, ...$this->sync->status($connection->company_id)]]);
    }

    public function dismiss(Request $request, string $issue): JsonResponse
    {
        $company = $this->company($request, Permissions::MANAGE);
        $model = SyncIssue::query()->where('company_id', $company)->find($issue) ?? abort(404, 'That item isn’t here.');
        $this->sync->dismiss($model);

        return response()->json(null, 204);
    }

    public function disconnect(Request $request): JsonResponse
    {
        $connection = $this->sync->connection($this->company($request, Permissions::MANAGE));
        if ($connection !== null) {
            $this->sync->disconnect($connection);
        }

        return response()->json(null, 204);
    }

    private function company(Request $request, string $permission): string
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);
        $company = (string) $data['company_id'];
        $this->access->assert($permission, $company, $permission === Permissions::VIEW ? 'You can’t see this company’s books.' : 'Only people who manage the books can change the sync.');

        return $company;
    }

    private function connection(Request $request): SyncConnection
    {
        return $this->sync->connection($this->company($request, Permissions::MANAGE)) ?? abort(404, 'This company isn’t connected to accounting software.');
    }
}
