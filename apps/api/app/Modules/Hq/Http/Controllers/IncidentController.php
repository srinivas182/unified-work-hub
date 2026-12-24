<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Cells;
use App\Modules\Hq\Models\HqIncident;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqAudit;
use App\Modules\Hq\Services\PlatformSettings;
use App\Modules\Hq\Services\StatusPage;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Incidents on the public status page, written in HQ (Sprint 31B). */
final readonly class IncidentController
{
    public function __construct(private StatusPage $status, private Cells $cells, private PlatformSettings $platform, private HqAudit $audit) {}

    /** @response array{data: array<string, mixed>} */
    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->status->snapshot() + ['cells' => array_column($this->cells->serving(), 'key')]]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $keys = array_column($this->cells->serving(), 'key');
        $data = $request->validate([
            'title' => ['required', 'string', 'min:4', 'max:120'], 'impact' => ['required', Rule::in(['minor', 'major'])],
            'cells' => ['present', 'array'], 'cells.*' => [Rule::in($keys)], 'message' => ['required', 'string', 'min:4', 'max:1000'],
        ]);
        $incident = HqIncident::create(['title' => trim(strip_tags((string) $data['title'])), 'status' => 'investigating', 'impact' => $data['impact'],
            'cells' => array_values($data['cells']), 'updates' => [['at' => now()->toIso8601String(), 'status' => 'investigating', 'message' => trim(strip_tags((string) $data['message']))]],
            'started_at' => now()]);
        $this->audit->record('hq.incident.opened', 'incident', $incident->id, ['after' => ['title' => $incident->title]], $staff);

        return response()->json(['data' => $this->changed()], 201);
    }

    /** A new update: the status moves on, with a sentence for customers. */
    public function update(Request $request, string $incident): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::CUSTOMERS_PAUSE);
        $data = $request->validate(['status' => ['required', Rule::in(HqIncident::STATUSES)], 'message' => ['required', 'string', 'min:4', 'max:1000']]);
        $row = HqIncident::query()->findOrFail($incident);
        if ($row->resolved_at !== null) {
            throw new ProblemException(409, 'resolved', 'Already resolved', 'This incident is resolved. Open a new one if it’s back.');
        }
        $row->forceFill(['status' => $data['status'], 'updates' => [...$row->updates, ['at' => now()->toIso8601String(), 'status' => $data['status'], 'message' => trim(strip_tags((string) $data['message']))]],
            'resolved_at' => $data['status'] === 'resolved' ? now() : null])->save();
        $this->audit->record('hq.incident.'.$data['status'], 'incident', $row->id, [], $staff);

        return response()->json(['data' => $this->changed()]);
    }

    /** @return array<string, mixed> */
    private function changed(): array
    {
        $this->status->publish();
        $this->cells->putToAll('platform/settings', ['settings' => $this->platform->feed()]);

        return $this->status->snapshot() + ['cells' => array_column($this->cells->serving(), 'key')];
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
