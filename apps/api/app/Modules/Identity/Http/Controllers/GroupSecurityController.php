<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Requests\GroupSecurityInput;
use App\Modules\Identity\Models\GroupPolicy;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\MembershipContext;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;

final class GroupSecurityController
{
    /**
     * Sign-in rules for the group.
     *
     * Group owners can make two-step sign-in compulsory for everyone.
     *
     * @response array{data: array{require_two_factor: bool}}
     */
    public function show(): JsonResponse
    {
        return response()->json(['data' => ['require_two_factor' => GroupPolicy::query()->value('require_two_factor') === true]]);
    }

    /** Change sign-in rules for the group (group owners only). */
    public function update(GroupSecurityInput $request, MembershipContext $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($memberships->roleIn($user->id) !== Membership::ROLE_GROUP_OWNER) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only group owners can change sign-in rules.');
        }

        $policy = GroupPolicy::query()->first() ?? new GroupPolicy;
        $policy->fill(['require_two_factor' => $request->boolean('require_two_factor')])->save();

        return response()->json(['data' => ['require_two_factor' => $policy->require_two_factor]]);
    }
}
