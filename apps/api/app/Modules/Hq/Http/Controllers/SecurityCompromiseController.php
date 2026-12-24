<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqSecurityCompromise;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\SecurityCompromises;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The security-compromise log in HQ (Sprint 31D). */
final readonly class SecurityCompromiseController
{
    public function __construct(private SecurityCompromises $compromises, private Customers $customers) {}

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
            'title' => ['required', 'string', 'min:5', 'max:160'],
            'found_at' => ['required', 'date', 'before_or_equal:now'],
            'what_happened' => ['required', 'string', 'min:10', 'max:4000'],
            'data_kinds' => ['required', 'string', 'min:3', 'max:1000'],
            'group_ids' => ['present', 'array', 'max:500'],
            'group_ids.*' => ['uuid', 'distinct'],
            'ours' => ['boolean'],
            'people_estimate' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'what_to_do' => ['nullable', 'string', 'max:2000'],
        ]);
        /** @var list<string> $groups */
        $groups = array_values(array_map(strval(...), (array) $data['group_ids']));
        $this->compromises->record($staff, [
            'title' => trim((string) $data['title']), 'found_at' => (string) $data['found_at'], 'what_happened' => trim((string) $data['what_happened']),
            'data_kinds' => trim((string) $data['data_kinds']), 'group_ids' => $groups, 'ours' => (bool) ($data['ours'] ?? false),
            'people_estimate' => isset($data['people_estimate']) ? (int) $data['people_estimate'] : null,
            'what_to_do' => isset($data['what_to_do']) && trim((string) $data['what_to_do']) !== '' ? trim((string) $data['what_to_do']) : null,
        ]);

        return response()->json(['data' => $this->list()], 201);
    }

    public function tellCustomers(string $compromise): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $this->compromises->tellCustomers($staff, $compromise);

        return response()->json(['data' => $this->list()]);
    }

    public function regulator(Request $request, string $compromise): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:120'], 'not_needed' => ['nullable', 'string', 'min:10', 'max:2000']]);
        $this->compromises->regulator($staff, $compromise, isset($data['reference']) ? trim((string) $data['reference']) : null, isset($data['not_needed']) ? trim((string) $data['not_needed']) : null);

        return response()->json(['data' => $this->list()]);
    }

    public function contain(string $compromise): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $this->compromises->contain($staff, $compromise);

        return response()->json(['data' => $this->list()]);
    }

    public function close(Request $request, string $compromise): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:2000']]);
        $this->compromises->close($staff, $compromise, trim((string) $data['note']));

        return response()->json(['data' => $this->list()]);
    }

    /** @return list<array<string, mixed>> */
    private function list(): array
    {
        $staff = HqStaff::query()->pluck('name', 'id');

        return array_values(HqSecurityCompromise::query()->orderByRaw("case status when 'open' then 0 when 'contained' then 1 else 2 end")->orderByDesc('found_at')->limit(100)->get()
            ->map(fn (HqSecurityCompromise $c): array => $c->only(['id', 'title', 'status', 'what_happened', 'data_kinds', 'ours', 'people_estimate', 'what_to_do',
                'customers_told', 'regulator_ref', 'regulator_note', 'close_note']) + [
                    'workspaces' => array_map(fn (string $g): array => ['id' => $g, 'name' => $this->customers->find($g)->name ?? $g], $c->group_ids),
                    'found_at' => $c->found_at->toIso8601String(),
                    'customers_told_at' => $c->customers_told_at?->toIso8601String(),
                    'regulator_told_at' => $c->regulator_told_at?->toIso8601String(),
                    'contained_at' => $c->contained_at?->toIso8601String(),
                    'closed_at' => $c->closed_at?->toIso8601String(),
                    'recorded_by' => (string) ($staff[$c->recorded_by] ?? ''),
                    'hours_open' => (int) $c->found_at->diffInHours($c->closed_at ?? now()),
                ])->all());
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();
        if (! $staff instanceof HqStaff) {
            throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Sign in to HQ.');
        }

        return $staff;
    }
}
