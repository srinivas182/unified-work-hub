<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqAbuseReport;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqAudit;
use App\Support\Security\AbuseReportLink;
use App\Support\Security\SecurityAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Reports about emails sent by a workspace (Sprint 54B, ADR-0152): anyone can
 * report from the link in the email; HQ sees them on the Quarantines page and
 * decides. Reports never quarantine by themselves, so they can't be used to
 * knock a business offline.
 */
final readonly class AbuseReportController
{
    public function __construct(private Customers $customers, private HqAudit $audit) {}

    /**
     * Report an email.
     *
     * Send `ref` from the email's link. The answer is the same whether or not
     * the link was genuine.
     *
     * @unauthenticated
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ref' => ['nullable', 'string', 'max:400'],
            'kind' => ['required', Rule::in(HqAbuseReport::KINDS)],
            'details' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
        ]);
        $group = isset($data['ref']) ? AbuseReportLink::verify((string) $data['ref']) : null;
        HqAbuseReport::query()->create([
            'group_id' => $group !== null && $this->customers->find($group) !== null ? $group : null,
            'kind' => (string) $data['kind'],
            'details' => isset($data['details']) ? trim(strip_tags((string) $data['details'])) : null,
            'reporter_email' => isset($data['email']) ? mb_strtolower((string) $data['email']) : null,
            'ip_hash' => hash('sha256', (string) $request->ip().'|'.config('app.key')),
        ]);

        // Sprint 54D: several reports about one workspace in a day is worth a look straight away.
        if ($group !== null && HqAbuseReport::query()->where('group_id', $group)->where('created_at', '>=', now()->subDay())->count() >= 3) {
            SecurityAlerts::raise('abuse.reports', 'high', 'Several people reported a workspace’s emails today', ['reports_24h' => HqAbuseReport::query()->where('group_id', $group)->where('created_at', '>=', now()->subDay())->count()], $group);
        }

        return response()->json(['status' => 'thanks'], 202);
    }

    /**
     * Reports waiting for HQ, newest first, with the workspace and how many reports it has.
     *
     * @response array{data: list<array<string, mixed>>}
     */
    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);
        $reports = HqAbuseReport::query()->where('status', 'new')->latest()->limit(200)->get();
        $counts = HqAbuseReport::query()->whereNotNull('group_id')->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('group_id, count(*) as n')->groupBy('group_id')->pluck('n', 'group_id');

        return response()->json(['data' => $reports->map(fn (HqAbuseReport $r): array => [
            'id' => $r->id,
            'group_id' => $r->group_id,
            'workspace' => $r->group_id !== null ? $this->customers->find($r->group_id)?->name : null,
            'reports_30_days' => $r->group_id !== null ? (int) ($counts[$r->group_id] ?? 0) : 0,
            'kind' => $r->kind,
            'details' => $r->details,
            'reporter_email' => $r->reporter_email,
            'created_at' => $r->created_at->toIso8601ZuluString(),
        ])->values()->all()]);
    }

    /** Mark a report handled (a quarantine was asked for, or it was dealt with) or dismissed. */
    public function update(Request $request, string $report): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $data = $request->validate(['status' => ['required', Rule::in(['handled', 'dismissed'])]]);
        $r = HqAbuseReport::query()->findOrFail($report);
        $r->forceFill(['status' => (string) $data['status'], 'handled_by' => $staff->id, 'handled_at' => now()])->save();
        $this->audit->record('hq.abuse_report.'.$data['status'], 'abuse_report', $r->id, ['after' => ['group' => $r->group_id]], $staff);

        return response()->json(['status' => $r->status]);
    }

    private static function staff(): HqStaff
    {
        /** @var HqStaff $staff */
        $staff = Auth::guard('hq')->user();

        return $staff;
    }
}
