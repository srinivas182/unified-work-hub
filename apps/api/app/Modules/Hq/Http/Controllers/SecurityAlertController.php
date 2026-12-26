<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqSecurityAlert;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqAudit;
use App\Modules\Hq\Services\SecurityAlertInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Security alerts (Sprint 54D, ADR-0154): from the cells, and for HQ to review. */
final readonly class SecurityAlertController
{
    public function __construct(private SecurityAlertInbox $inbox, private Customers $customers, private HqAudit $audit) {}

    /** A cell sends an alert (signed internal call). */
    public function receive(Request $request, string $alert): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_.-]+$/'],
            'severity' => ['required', Rule::in(['medium', 'high', 'critical'])],
            'summary' => ['required', 'string', 'max:300'],
            'context' => ['present', 'array', 'max:20'],
            'group_id' => ['nullable', 'uuid'],
        ]);
        /** @var array<string, scalar|null> $context */
        $context = array_filter((array) $data['context'], static fn (mixed $v): bool => is_scalar($v) || $v === null);
        $this->inbox->receive($alert, (string) $request->attributes->get('uwh.key_id'), [
            'kind' => (string) $data['kind'], 'severity' => (string) $data['severity'], 'summary' => strip_tags((string) $data['summary']),
            'context' => $context, 'group_id' => isset($data['group_id']) ? (string) $data['group_id'] : null,
        ]);

        return response()->json(['status' => 'received'], 201);
    }

    /**
     * Alerts, newest first: open ones, then the last 30 days of those looked at.
     *
     * @response array{data: list<array<string, mixed>>}
     */
    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::SECURITY_MANAGE);
        $rows = HqSecurityAlert::query()->where(fn ($q) => $q->whereNull('acknowledged_at')->orWhere('created_at', '>=', now()->subDays(30)))
            ->orderByRaw('acknowledged_at is not null')->orderByDesc('created_at')->limit(200)->get();
        $names = HqStaff::query()->whereIn('id', $rows->pluck('acknowledged_by')->filter()->all())->pluck('name', 'id');

        return response()->json(['data' => $rows->map(fn (HqSecurityAlert $a): array => [
            'id' => $a->id, 'cell' => $a->cell, 'group_id' => $a->group_id,
            'workspace' => $a->group_id !== null ? $this->customers->find($a->group_id)?->name : null,
            'kind' => $a->kind, 'severity' => $a->severity, 'summary' => $a->summary, 'context' => $a->context,
            'created_at' => $a->created_at->toIso8601ZuluString(),
            'acknowledged' => $a->acknowledged_at === null ? null : ['by' => $names[$a->acknowledged_by] ?? null, 'at' => $a->acknowledged_at->toIso8601ZuluString()],
        ])->values()->all()]);
    }

    /** Mark an alert as looked at. */
    public function acknowledge(string $alert): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::SECURITY_MANAGE);
        $a = HqSecurityAlert::query()->findOrFail($alert);
        $a->forceFill(['acknowledged_by' => $staff->id, 'acknowledged_at' => now()])->save();
        $this->audit->record('hq.security_alert.acknowledged', 'security_alert', $a->id, ['after' => ['kind' => $a->kind]], $staff);

        return response()->json(['status' => 'acknowledged']);
    }

    private static function staff(): HqStaff
    {
        /** @var HqStaff $staff */
        $staff = Auth::guard('hq')->user();

        return $staff;
    }
}
