<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqSecurityReport;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\SecurityReports;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The security bug bounty: the public report form and hall of thanks, and HQ's triage (Sprint 46B). */
final readonly class SecurityReportController
{
    public function __construct(private SecurityReports $reports) {}

    /**
     * Report a security problem.
     *
     * @unauthenticated
     */
    public function store(Request $request): JsonResponse
    {
        /** @var array{name: string, email: string, title: string, details: string, affected?: string|null, credit?: bool, website?: string|null} $d */
        $d = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'email' => ['required', 'email', 'max:254'], 'title' => ['required', 'string', 'min:5', 'max:160'],
            'details' => ['required', 'string', 'min:30', 'max:20000'], 'affected' => ['nullable', 'string', 'max:300'], 'credit' => ['sometimes', 'boolean'],
            'website' => ['nullable', 'string', 'max:0']]); // a field people never see: bots fill it in

        return response()->json(['data' => ['reference' => $this->reports->submit($d, (string) $request->ip())]], 201);
    }

    /**
     * The hall of thanks.
     *
     * @unauthenticated
     */
    public function thanks(): JsonResponse
    {
        return response()->json(['data' => ['thanks' => $this->reports->thanks(), 'rewards' => SecurityReports::REWARDS]]);
    }

    public function index(Request $request): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::SECURITY_MANAGE);
        $d = $request->validate(['status' => ['nullable', Rule::in(HqSecurityReport::STATUSES)]]);

        return response()->json(['data' => $this->reports->list(isset($d['status']) ? (string) $d['status'] : null)]);
    }

    public function update(Request $request, string $report): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::SECURITY_MANAGE);
        /** @var array{status: string, severity?: string|null, reward_minor?: int|null, note?: string|null, paid?: bool} $d */
        $d = $request->validate(['status' => ['required', Rule::in(HqSecurityReport::STATUSES)], 'severity' => ['nullable', Rule::in(HqSecurityReport::SEVERITIES)],
            'reward_minor' => ['nullable', 'integer', 'min:0', 'max:20000000'], 'note' => ['nullable', 'string', 'max:2000'], 'paid' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->reports->answer($report, $d, $staff)]);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
