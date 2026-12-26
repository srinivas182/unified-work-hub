<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\LaunchScopeItem;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\LaunchScope;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** HQ → Launch scope (Sprint 50, ADR-0143; industry fit from Sprint 51). */
final readonly class LaunchScopeController
{
    public function __construct(private LaunchScope $scope) {}

    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->scope->board()]);
    }

    public function decide(Request $request, string $key): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PACKAGES_MANAGE);
        $d = $request->validate(['decision' => ['required', Rule::in(LaunchScopeItem::DECISIONS)], 'note' => ['nullable', 'string', 'max:500']]);
        $this->scope->decide($key, (string) $d['decision'], isset($d['note']) ? (string) $d['note'] : null, $staff);

        return response()->json(['data' => $this->scope->board()]);
    }

    public function decideMany(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PACKAGES_MANAGE);
        $d = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.key' => ['required', 'string', 'regex:/^(module|pack):[a-z0-9_-]{2,60}$/'],
            'items.*.decision' => ['required', Rule::in(LaunchScopeItem::DECISIONS)],
            'items.*.note' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var list<array{key: string, decision: string, note?: string|null}> $items */
        $items = array_values($d['items']);
        $this->scope->decideMany($items, $staff);

        return response()->json(['data' => $this->scope->board()]);
    }

    public function confirm(): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PACKAGES_MANAGE);
        $this->scope->confirm($staff);

        return response()->json(['data' => $this->scope->board()]);
    }

    public function fit(Request $request, string $key): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PILOT_MANAGE);
        $d = $request->validate(['business' => ['present', 'nullable', 'string', 'min:2', 'max:160'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->scope->confirmFit($key, isset($d['business']) ? (string) $d['business'] : null, isset($d['note']) ? (string) $d['note'] : null, $staff);

        return response()->json(['data' => $this->scope->board()]);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
