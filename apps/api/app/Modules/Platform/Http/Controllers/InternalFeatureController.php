<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Support\Features\FeatureFlags;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** HQ switches features on or off for one workspace (signed call from the control plane, ADR-0021). */
final class InternalFeatureController
{
    public function update(Request $request, string $group): JsonResponse
    {
        $data = $request->validate([
            'features' => ['required', 'array', 'max:100'],
            'features.*' => ['nullable', 'boolean'],
        ]);

        /** @var array<string, bool|null> $features */
        $features = $data['features'];
        foreach ($features as $flag => $value) {
            if (! in_array($flag, FeatureFlags::ALL, true)) {
                continue; // A newer HQ may know flags this cell doesn't yet.
            }
            match ($value) {
                true => FeatureFlags::activateForGroup($flag, $group),
                false => FeatureFlags::deactivateForGroup($flag, $group),
                null => FeatureFlags::resetForGroup($flag, $group),
            };
        }

        return response()->json(['data' => FeatureFlags::forGroup($group)]);
    }
}
