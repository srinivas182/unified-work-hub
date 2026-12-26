<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\Launch;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** HQ → Launch (Sprint 52, ADR-0145): open the doors, the sign-up brake, monitoring and the support rota. */
final readonly class LaunchController
{
    public function __construct(private Launch $launch) {}

    public function show(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => $this->launch->state() + ['rota' => $this->launch->rota(), 'staff' => $this->launch->staff()]]);
    }

    public function open(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PLATFORM_MANAGE);
        $d = $request->validate(['override' => ['nullable', 'string', 'max:500']]);
        $reach = $this->launch->open($staff, isset($d['override']) ? (string) $d['override'] : null);

        return response()->json(['data' => $this->launch->state() + ['rota' => $this->launch->rota(), 'reach' => $reach]]);
    }

    public function signUps(Request $request): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PLATFORM_MANAGE);
        $d = $request->validate(['mode' => ['required', 'in:open,waitlist']]);
        $reach = $this->launch->signUps((string) $d['mode'], $staff);

        return response()->json(['data' => $this->launch->state() + ['rota' => $this->launch->rota(), 'reach' => $reach]]);
    }

    public function rota(Request $request, string $date): JsonResponse
    {
        $staff = self::staff();
        HqAccess::authorize($staff, HqAccess::PILOT_MANAGE);
        $d = $request->validate(['primary_id' => ['required', 'uuid'], 'backup_id' => ['nullable', 'uuid'], 'note' => ['nullable', 'string', 'max:200']]);
        if (\DateTimeImmutable::createFromFormat('!Y-m-d', $date) === false) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Use a date like 2027-05-10.');
        }
        $this->launch->setRota($date, (string) $d['primary_id'], isset($d['backup_id']) ? (string) $d['backup_id'] : null, isset($d['note']) ? (string) $d['note'] : null, $staff);

        return response()->json(['data' => $this->launch->rota()]);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
