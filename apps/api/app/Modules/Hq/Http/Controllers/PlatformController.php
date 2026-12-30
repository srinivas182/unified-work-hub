<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Platform keys (ADR-0043): set in the HQ console, sent to every cell, so
 * nobody edits server files. Secrets are never returned.
 */
final readonly class PlatformController
{
    public function __construct(private PlatformSettings $settings) {}

    /**
     * Platform keys and where each comes from (`hq`, `server` or null).
     *
     * @response array{data: list<array{key: string, name: string, used_for: string, console_url: string, steps: list<string>, redirects: list<string>, ready: bool, fields: list<array<string, mixed>>}>}
     */
    public function index(): JsonResponse
    {
        $this->authorize();

        return response()->json(['data' => $this->settings->list()]);
    }

    /**
     * Saves a group of keys and sends them to every cell. Leave a secret empty
     * to keep it; leave a text field empty to go back to the server file.
     *
     * @response array{data: list<array<string, mixed>>, cells: array{reached: int, failed: list<string>}}
     */
    public function update(Request $request, string $group): JsonResponse
    {
        $staff = $this->authorize();
        $data = $request->validate(['values' => ['required', 'array', 'max:10'], 'values.*' => ['nullable', 'string', 'max:4000']]);
        $values = [];
        foreach ((array) $data['values'] as $key => $value) {
            if (is_string($key)) {
                $values[$key] = is_string($value) ? $value : '';
            }
        }
        $cells = $this->settings->save($group, $values, $staff);

        return response()->json(['data' => $this->settings->list(), 'cells' => $cells]);
    }

    /**
     * Checks a group's keys with the provider where it allows that.
     *
     * @response array{data: array{ok: bool, message: string}}
     */
    public function test(string $group): JsonResponse
    {
        $staff = $this->authorize();

        return response()->json(['data' => $this->settings->test($group, $staff)]);
    }

    /** Every key set in HQ, for cells (signed internal call). */
    public function feed(): JsonResponse
    {
        return response()->json(['data' => $this->settings->feed()]);
    }

    private function authorize(): HqStaff
    {
        $staff = Auth::guard('hq')->user();
        $staff = $staff instanceof HqStaff ? $staff : throw new \LogicException('HQ staff expected.');
        HqAccess::authorize($staff, HqAccess::PLATFORM_MANAGE);

        return $staff;
    }
}
