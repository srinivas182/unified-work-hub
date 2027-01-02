<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\Billing\Billing;
use App\Modules\Hq\Services\HqAccess;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/** A customer's billing in HQ: how they pay, retries, refunds and chargebacks (R1, ADR-0167). */
final readonly class CustomerBillingController
{
    public function __construct(private Billing $billing, private Customers $customers) {}

    public function show(string $group): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);
        $this->exists($group);

        return response()->json(['data' => $this->billing->forHq($group)]);
    }

    private function exists(string $group): void
    {
        if ($this->customers->find($group) === null) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That customer doesn’t exist.');
        }
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
