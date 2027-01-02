<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Presenters\AccountPresenter;
use App\Modules\Identity\Http\Presenters\PeoplePresenter;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Services\SignUpService;
use App\Modules\Identity\Services\TwoFactorPolicy;
use App\Modules\Organisation\Contracts\Entitlements;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Contracts\WorkspaceStage;
use App\Support\Modules\ModuleSwitches;
use App\Support\Security\SendingLimit;
use App\Support\Security\TestTwoFactorCode;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MeController
{
    /**
     * The signed-in person.
     *
     * Their account, this workspace, their roles and permissions, and when
     * two-step sign-in must be set up by (if the group requires it).
     */
    public function show(
        Request $request,
        Organisations $organisations,
        PermissionResolver $permissions,
        PeoplePresenter $presenter,
        TwoFactorPolicy $twoFactor,
        TenantContextManager $tenancy,
        ModuleSwitches $modules,
        Entitlements $entitlements,
        WorkspaceStage $stage,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $group = $organisations->currentGroup();

        $memberships = Membership::query()->active()->where('user_id', $user->id)->with('customRole')->get()
            ->map(fn (Membership $m): array => [
                'company_id' => $m->company_id,
                'role' => $m->role,
                'role_id' => $m->role_id,
                'role_name' => $presenter->roleName($m->role, $m->customRole),
            ])->values()->all();

        $effective = $permissions->for($user->id);
        $due = $twoFactor->dueAt($user);

        return response()->json(['data' => [
            'user' => AccountPresenter::user($user),
            // A demo hub from the website, not kept yet (Sprint 30A).
            'demo' => SignUpService::isDemo($user->email),
            // Our support on WhatsApp, for the help menu (Sprint 30B).
            'help' => ['whatsapp' => SignUpController::whatsapp('support')],
            'workspace' => $group === null ? null : [
                'name' => $group->name,
                'host' => $group->primaryHost,
                'companies' => collect($group->companies)->map(fn (string $name, string $id): array => ['id' => $id, 'name' => $name])->values()->all(),
                // Sprint 48A/B: setup (sample information only), ready or live.
                'stage' => $stage->current(),
            ],
            'memberships' => $memberships,
            // What the person may do, so screens can hide what they can't (the API still checks every call).
            'permissions' => [
                'owner' => $effective->owner,
                'group' => array_values(array_unique([...$effective->groupScoped, ...$effective->everywhere])),
                'companies' => (object) collect($tenancy->current()->companyIds ?? [])
                    ->mapWithKeys(fn (string $id): array => [$id => $effective->inCompany($id)])->all(),
                'guest_company_ids' => $effective->guestCompanyIds,
            ],
            // Optional modules a company has switched off, so screens hide them (ADR-0065).
            'modules_off' => (object) $modules->offFor($tenancy->current()->companyIds ?? []),
            // Modules the package doesn't include, with the package that does (Sprint 29A).
            'modules_locked' => (object) $entitlements->locked(),
            // The free trial while it lasts (Sprint 29B).
            'trial' => $entitlements->trial(),
            // past_due when this month's payment didn't go through (Sprint 29C).
            'package_status' => $entitlements->status(),
            'two_factor_due_at' => $due?->toIso8601String(),
            // A test server (fixed two-step code, Test emails page); never true in production.
            'test_server' => TestTwoFactorCode::active(),
            // Sprint 54B: today's email cap was reached, so the app can say why emails are waiting.
            'sending_paused' => ($g = $tenancy->current()?->groupId) !== null && SendingLimit::pausedToday($g),
        ]]);
    }
}
