<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\PasskeyService;
use App\Support\Features\FeatureFlags;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PasskeyController
{
    /**
     * Start adding a passkey.
     *
     * Groundwork: only available when the `passkeys` feature is on for the group.
     */
    public function options(Request $request, PasskeyService $passkeys): JsonResponse
    {
        if (! FeatureFlags::activeForGroup(FeatureFlags::PASSKEYS, (string) $request->attributes->get('uwh.group_id'))) {
            throw new ProblemException(404, 'feature-off', 'Not available yet', 'Passkeys aren’t available in this workspace yet.');
        }

        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $passkeys->registrationOptions($user, $request->getHost())]);
    }
}
