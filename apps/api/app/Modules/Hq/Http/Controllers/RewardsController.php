<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\Billing\Rewards;
use App\Modules\Hq\Services\HqAccess;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** A customer's rewards in HQ: what they earned and used, and thank-you credit from staff (Sprint 30D). */
final readonly class RewardsController
{
    public function __construct(private Rewards $rewards, private Customers $customers) {}

    /** @response array{data: array{balance: int, idea: int, bug: int, lines: list<array{kind: string, amount: int, note: string|null, date: string}>}} */
    public function show(string $group): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);
        $this->exists($group);

        return response()->json(['data' => $this->rewards->statement($group)]);
    }

    public function goodwill(Request $request, string $group): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::SUBSCRIPTIONS_MANAGE);
        $this->exists($group);
        $data = $request->validate(['amount' => ['required', 'integer', 'min:100', 'max:500000'], 'note' => ['required', 'string', 'min:3', 'max:200']]);
        $this->rewards->goodwill($group, (int) $data['amount'], trim(strip_tags((string) $data['note'])), $staff->id);

        return response()->json(['data' => $this->rewards->statement($group)], 201);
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
