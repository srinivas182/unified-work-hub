<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqQuarantine;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\Quarantines;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Quarantines in HQ (Sprint 31C): ask, approve (someone else), withdraw, lift. */
final readonly class QuarantineController
{
    public function __construct(private Quarantines $quarantines, private Customers $customers) {}

    /** @response array{data: list<array<string, mixed>>} */
    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->list()]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $data = $request->validate([
            'group_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'evidence' => ['required', 'string', 'min:10', 'max:10000'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $this->quarantines->request($staff, (string) $data['group_id'], trim((string) $data['reason']), trim((string) $data['evidence']), trim(strip_tags((string) $data['message'])));

        return response()->json(['data' => $this->list()], 201);
    }

    public function approve(string $quarantine): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $this->quarantines->approve($staff, $quarantine);

        return response()->json(['data' => $this->list()]);
    }

    public function cancel(string $quarantine): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $this->quarantines->cancel($staff, $quarantine);

        return response()->json(['data' => $this->list()]);
    }

    public function release(Request $request, string $quarantine): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:2000']]);
        $this->quarantines->release($staff, $quarantine, trim((string) $data['note']));

        return response()->json(['data' => $this->list()]);
    }

    /** @return list<array<string, mixed>> */
    private function list(): array
    {
        $staff = HqStaff::query()->pluck('name', 'id');

        return array_values(HqQuarantine::query()->orderByRaw("case status when 'requested' then 0 when 'active' then 1 else 2 end")->orderByDesc('requested_at')->limit(100)->get()
            ->map(fn (HqQuarantine $q): array => $q->only(['id', 'group_id', 'status', 'reason', 'evidence', 'message', 'release_note']) + [
                'workspace' => $this->customers->find($q->group_id)?->name,
                'requested_by' => $staff[$q->requested_by] ?? null, 'requested_by_id' => $q->requested_by,
                'approved_by' => $q->approved_by !== null ? ($staff[$q->approved_by] ?? null) : null,
                'released_by' => $q->released_by !== null ? ($staff[$q->released_by] ?? null) : null,
                'requested_at' => $q->requested_at->toIso8601String(), 'approved_at' => $q->approved_at?->toIso8601String(), 'released_at' => $q->released_at?->toIso8601String(),
            ])->all());
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
