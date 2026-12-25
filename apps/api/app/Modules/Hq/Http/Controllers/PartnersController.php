<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\Partners\Partners;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** HQ → Partners (Sprint 46A, ADR-0131). */
final readonly class PartnersController
{
    public function __construct(private Partners $partners) {}

    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->partners->list()]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::SUBSCRIPTIONS_MANAGE);
        /** @var array{name: string, email: string, contact_name: string, code?: string|null, commission_percent?: int|null, commission_months?: int|null} $d */
        $d = $request->validate(['name' => ['required', 'string', 'min:2', 'max:160'], 'contact_name' => ['required', 'string', 'min:2', 'max:120'], 'email' => ['required', 'email', 'max:254'],
            'code' => ['nullable', 'string', 'max:10'], 'commission_percent' => ['nullable', 'integer', 'min:1', 'max:50'], 'commission_months' => ['nullable', 'integer', 'min:1', 'max:60']]);

        return response()->json(['data' => $this->partners->create($d, $staff)], 201);
    }

    public function show(string $partner): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->partners->show($partner)]);
    }

    public function update(Request $request, string $partner): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::SUBSCRIPTIONS_MANAGE);
        /** @var array{status?: string, commission_percent?: int, commission_months?: int, payout_details?: string|null} $d */
        $d = $request->validate(['status' => ['sometimes', 'in:active,paused'], 'commission_percent' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'commission_months' => ['sometimes', 'integer', 'min:1', 'max:60'], 'payout_details' => ['sometimes', 'nullable', 'string', 'max:60', 'regex:/^[^0-9]*(\d{0,4}[^0-9]*)$/']]);

        return response()->json(['data' => $this->partners->change($partner, $d, $staff)]);
    }

    public function payout(Request $request, string $partner): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::SUBSCRIPTIONS_MANAGE);
        $d = $request->validate(['amount' => ['required', 'integer', 'min:100', 'max:100000000'], 'note' => ['required', 'string', 'min:3', 'max:200']]);

        return response()->json(['data' => $this->partners->payout($partner, (int) $d['amount'], trim(strip_tags((string) $d['note'])), $staff)], 201);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
