<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Presenters\PeoplePresenter;
use App\Modules\Identity\Http\Requests\RoleInput;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Roles\RoleCatalogue;
use App\Modules\Identity\Roles\SystemRole;
use App\Modules\Identity\Services\RoleService;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleRegistry;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class RoleController
{
    public function __construct(
        private RoleService $roles,
        private RoleCatalogue $catalogue,
        private PeoplePresenter $presenter,
    ) {}

    /**
     * Roles.
     *
     * Built-in roles and this group's custom roles, plus every permission
     * with a plain-language label. `sensitive` permissions show hidden
     * fields (e.g. contact details, later salaries).
     *
     * @response array{data: array{system: list<array<string, mixed>>, custom: list<array<string, mixed>>}, permissions: list<array{key: string, label: string, scope: string, sensitive: bool, module: string, module_name: string}>, ceilings: array<string, list<string>>}
     */
    public function index(ModuleRegistry $modules): JsonResponse
    {
        $custom = Role::query()->orderBy('name')->get();
        $counts = Membership::query()->whereIn('role_id', $custom->modelKeys())
            ->selectRaw('role_id, count(*) as n')->groupBy('role_id')->pluck('n', 'role_id');

        $permissions = [];
        foreach ($modules->permissionDetails() as $key => $detail) {
            $permissions[] = [
                'key' => $key,
                'label' => $detail['label'],
                'scope' => $detail['scope'],
                'sensitive' => $detail['sensitive'],
                'module' => $detail['module'],
                'module_name' => $modules->get($detail['module'])->name ?? $detail['module'],
            ];
        }

        return response()->json([
            'data' => [
                'system' => array_values(array_map($this->presenter->systemRole(...), $this->catalogue->all())),
                'custom' => $custom->map(fn (Role $r): array => $this->presenter->customRole($r, (int) ($counts[$r->id] ?? 0)))->values()->all(),
            ],
            'permissions' => $permissions,
            'ceilings' => [
                SystemRole::LEVEL_GROUP => $this->catalogue->ceiling(SystemRole::LEVEL_GROUP),
                SystemRole::LEVEL_COMPANY => $this->catalogue->ceiling(SystemRole::LEVEL_COMPANY),
                SystemRole::LEVEL_GUEST => $this->catalogue->ceiling(SystemRole::LEVEL_GUEST),
            ],
        ]);
    }

    /**
     * Create a custom role.
     *
     * Start from a built-in role (`base`) and choose its permissions. Leave
     * `company_id` empty to use the role in every company.
     *
     * @response 201 array{data: array<string, mixed>}
     */
    public function store(RoleInput $request, TenantContextManager $tenancy): JsonResponse
    {
        $companyId = $request->filled('company_id') ? $request->string('company_id')->value() : null;
        if ($companyId !== null && $tenancy->current()?->canSeeCompany($companyId) !== true) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a company you belong to.',
                ['errors' => ['company_id' => ['Choose a company you belong to.']]]);
        }

        $role = $this->roles->create(self::actor($request), $request->cleanName(), $request->cleanDescription(),
            $request->string('base')->value(), $request->permissions(), $companyId);

        return response()->json(['data' => $this->presenter->customRole($role)], 201);
    }

    /** Change a custom role. People with the role get the change straight away. */
    public function update(RoleInput $request, string $role): JsonResponse
    {
        $model = Role::query()->findOrFail($role);
        $model = $this->roles->update(self::actor($request), $model, $request->cleanName(), $request->cleanDescription(), $request->permissions());
        $members = Membership::query()->where('role_id', $model->id)->count();

        return response()->json(['data' => $this->presenter->customRole($model, $members)]);
    }

    /** Delete a custom role nobody has. */
    public function destroy(Request $request, string $role): JsonResponse
    {
        $this->roles->delete(self::actor($request), Role::query()->findOrFail($role));

        return response()->json(['status' => 'deleted']);
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
