<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\SignUpSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Self sign-up and the free trial (Sprint 29B). */
final readonly class SignUpSettingsController
{
    public function __construct(private SignUpSettings $signUps) {}

    /** @response array{data: array{trial: bool, trial_package: string|null, after_trial_package: string|null, packages: list<array{key: string, name: string, trial_days: int}>, trials_running: int}} */
    public function show(): JsonResponse
    {
        $this->authorize();

        return response()->json(['data' => $this->signUps->show()]);
    }

    /**
     * Saves and sends the switch to every cell straight away.
     *
     * @response array{data: array<string, mixed>, cells: array{reached: int, failed: list<string>}}
     */
    public function update(Request $request): JsonResponse
    {
        $staff = $this->authorize();
        $data = $request->validate([
            'trial' => ['required', 'boolean'],
            'trial_package' => ['present', 'nullable', 'string', 'max:60'],
            'after_trial_package' => ['present', 'nullable', 'string', 'max:60'],
        ]);
        $cells = $this->signUps->save($staff, (bool) $data['trial'],
            is_string($data['trial_package']) ? $data['trial_package'] : null, is_string($data['after_trial_package']) ? $data['after_trial_package'] : null);

        return response()->json(['data' => $this->signUps->show(), 'cells' => $cells]);
    }

    private function authorize(): HqStaff
    {
        $staff = Auth::guard('hq')->user();
        $staff = $staff instanceof HqStaff ? $staff : throw new \LogicException('HQ staff expected.');
        HqAccess::authorize($staff, HqAccess::PLATFORM_MANAGE);

        return $staff;
    }
}
