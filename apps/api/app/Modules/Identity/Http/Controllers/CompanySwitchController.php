<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\HandoffService;
use App\Modules\Identity\Services\WebUrl;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

final class CompanySwitchController
{
    /**
     * Switch company.
     *
     * When the company has its own web address, returns a link that opens it
     * already signed in (single-use, 2 minutes). Otherwise `url` is null and
     * the app switches in place. Mobile always switches in place.
     *
     * @response array{url: string|null}
     */
    public function __invoke(
        Request $request,
        Organisations $organisations,
        HandoffService $handoffs,
        TenantContextManager $tenancy,
    ): JsonResponse {
        $request->validate(['company_id' => ['required', 'uuid']]);
        $companyId = $request->string('company_id')->value();
        $context = $tenancy->current();

        if ($context === null || ! $context->canSeeCompany($companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have access to that company.');
        }

        /** @var User $user */
        $user = $request->user();
        $host = $organisations->companyHost($companyId);

        if ($user->currentAccessToken() instanceof PersonalAccessToken || $host === null || $host === strtolower($request->getHost())) {
            return response()->json(['url' => null]);
        }

        $code = $handoffs->create($user, $context->groupId, twoFactorPassed: $user->hasTwoFactor());

        return response()->json(['url' => WebUrl::to($host, 'welcome', ['code' => $code])]);
    }
}
