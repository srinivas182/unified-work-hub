<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\LaunchReadiness;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** HQ → Launch readiness (Sprint 51, ADR-0144). */
final readonly class LaunchReadinessController
{
    public function __construct(private LaunchReadiness $readiness) {}

    public function index(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->readiness->board()]);
    }

    public function confirm(Request $request, string $key): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PLATFORM_MANAGE);
        $d = $request->validate(['done' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:1000'], 'link' => ['nullable', 'url:https', 'max:500']]);
        $this->readiness->confirm($key, (bool) $d['done'], isset($d['note']) ? (string) $d['note'] : null, isset($d['link']) ? (string) $d['link'] : null, $staff);

        return response()->json(['data' => $this->readiness->board()]);
    }

    public function loadTest(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PLATFORM_MANAGE);
        $d = $request->validate(['people' => ['nullable', 'integer', 'min:10', 'max:5000'], 'vus' => ['nullable', 'integer', 'min:1', 'max:2000'], 'duration' => ['nullable', 'regex:/^\d{1,3}m$/']]);

        return response()->json(['data' => $this->readiness->startLoadTest((int) ($d['people'] ?? 200), (int) ($d['vus'] ?? 200), (string) ($d['duration'] ?? '10m'), $staff)]);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
