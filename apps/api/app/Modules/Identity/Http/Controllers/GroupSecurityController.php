<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Http\Requests\GroupSecurityInput;
use App\Modules\Identity\Models\GroupPolicy;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Services\TwoFactorPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class GroupSecurityController
{
    public function __construct(private TwoFactorPolicy $twoFactor, private AuditTrail $audit) {}

    /**
     * Sign-in rules for the group.
     *
     * Group owners can make two-step sign-in compulsory. People then get
     * `two_factor_grace_days` to set it up before they are locked to set-up.
     *
     * @response array{data: array{require_two_factor: bool, two_factor_grace_days: int, two_factor_required_at: string|null}}
     */
    public function show(): JsonResponse
    {
        return response()->json(['data' => self::present($this->twoFactor->policy())]);
    }

    /** Change sign-in rules for the group. */
    public function update(GroupSecurityInput $request): JsonResponse
    {
        Gate::authorize(Permissions::POLICY_UPDATE);

        $policy = $this->twoFactor->policy() ?? new GroupPolicy;
        $before = self::present($policy);
        $require = $request->boolean('require_two_factor');
        $policy->fill([
            'require_two_factor' => $require,
            'two_factor_grace_days' => $request->integer('two_factor_grace_days', $policy->two_factor_grace_days ?? 7),
            // The grace period starts when the rule is switched on.
            'two_factor_required_at' => $require ? ($policy->require_two_factor ? $policy->two_factor_required_at : now()) : null,
        ])->save();
        $this->twoFactor->forget();

        $after = self::present($policy);
        $this->audit->record('identity.policy.updated', 'group_policy', $policy->group_id, changes: ['before' => $before, 'after' => $after]);

        return response()->json(['data' => $after]);
    }

    /** @return array{require_two_factor: bool, two_factor_grace_days: int, two_factor_required_at: string|null} */
    private static function present(?GroupPolicy $policy): array
    {
        return [
            'require_two_factor' => $policy?->require_two_factor === true,
            'two_factor_grace_days' => $policy->two_factor_grace_days ?? 7,
            'two_factor_required_at' => $policy?->two_factor_required_at?->toIso8601String(),
        ];
    }
}
