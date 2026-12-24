<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\ControlPlane\Data\CustomerSummary;
use App\Modules\Hq\Http\Presenters\HqPresenter;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\CustomerAccount;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\Quarantines;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final readonly class CustomerController
{
    public function __construct(private Customers $customers, private CustomerAccount $accounts, private HqPresenter $presenter) {}

    /**
     * Customers.
     *
     * Every workspace, newest first, with its package, seats and status.
     * Search by name, slug or web address.
     *
     * @response array{data: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, total: int}}
     */
    public function index(Request $request): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);
        $request->validate(['q' => ['sometimes', 'string', 'max:120'], 'status' => ['sometimes', 'in:trial,active,suspended,quarantined']]);

        $page = $this->customers->search($request->filled('q') ? $request->string('q')->value() : null,
            $request->filled('status') ? $request->string('status')->value() : null);

        return response()->json([
            'data' => $this->presenter->customers(array_values($page->items())),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** One customer: details, subscription and feature switches. */
    public function show(string $group): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->presenter->customerDetail($this->find($group))]);
    }

    /** Pause a workspace. Its people can't sign in until it is restored. */
    public function pause(Request $request, string $group): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_PAUSE);
        if (app(Quarantines::class)->openFor($group) !== null) {
            throw new ProblemException(409, 'quarantined', 'Quarantine in hand', 'This workspace has a quarantine asked for or in place. Use Quarantines to approve, withdraw or lift it.');
        }
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $this->accounts->pause($this->find($group)->groupId, $request->string('reason')->value());

        return response()->json(['data' => $this->presenter->customerDetail($this->find($group))]);
    }

    /** Restore a paused workspace. */
    public function resume(string $group): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_PAUSE);
        if (app(Quarantines::class)->openFor($group) !== null) {
            throw new ProblemException(409, 'quarantined', 'Quarantine in hand', 'This workspace has a quarantine asked for or in place. Use Quarantines to approve, withdraw or lift it.');
        }
        $this->accounts->resume($this->find($group)->groupId);

        return response()->json(['data' => $this->presenter->customerDetail($this->find($group))]);
    }

    /** Set the package and number of paid seats. Guests are free. */
    public function subscription(Request $request, string $group): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::SUBSCRIPTIONS_MANAGE);
        $data = $request->validate([
            'package_id' => ['required', 'uuid'],
            'seats' => ['required', 'integer', 'min:1', 'max:100000'],
            'status' => ['required', 'in:trial,active,cancelled'],
            'trial_ends_on' => ['nullable', 'date', 'required_if:status,trial'],
        ]);
        $this->accounts->subscribe($this->find($group)->groupId, (string) $data['package_id'], (int) $data['seats'], (string) $data['status'],
            $request->filled('trial_ends_on') ? $request->date('trial_ends_on') : null);

        return response()->json(['data' => $this->presenter->customerDetail($this->find($group))]);
    }

    /** Switch a feature on or off for this customer, or back to what their package says (null). */
    public function feature(Request $request, string $group, string $feature): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::FEATURES_MANAGE);
        $request->validate(['enabled' => ['present', 'nullable', 'boolean']]);
        $enabled = $request->input('enabled');
        $this->accounts->setFeature(self::staff(), $this->find($group)->groupId, $feature, $enabled === null ? null : (bool) $enabled);

        return response()->json(['data' => $this->presenter->customerDetail($this->find($group))]);
    }

    private function find(string $group): CustomerSummary
    {
        return $this->customers->find($group) ?? throw new ProblemException(404, 'not-found', 'Not found', 'No customer with this id.');
    }

    private static function staff(): HqStaff
    {
        /** @var HqStaff $staff */
        $staff = Auth::guard('hq')->user();

        return $staff;
    }
}
