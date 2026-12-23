<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Permissions;
use App\Modules\Organisation\Services\CompanyModules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Settings → Modules (Sprint 26C, ADR-0065). */
final readonly class ModuleController
{
    public function __construct(private CompanyModules $modules) {}

    /** What each module does and can see, and whether it's on for this company. */
    public function index(string $company): JsonResponse
    {
        $this->company($company, Permissions::COMPANY_VIEW);

        return response()->json(['data' => $this->modules->list($company)]);
    }

    /** Switch an optional module on or off for this company. Its data is kept either way. */
    public function update(Request $request, string $company, string $module): JsonResponse
    {
        $this->company($company, Permissions::COMPANY_MANAGE);
        $d = $request->validate(['on' => ['required', 'boolean']]);

        return response()->json(['data' => $this->modules->switch($company, $module, (bool) $d['on'])]);
    }

    /** Try a module the package doesn't include, free for the package's trial days (Sprint 29A). */
    public function trial(string $company, string $module): JsonResponse
    {
        $this->company($company, Permissions::COMPANY_MANAGE);

        return response()->json(['data' => $this->modules->tryModule($company, $module)]);
    }

    /** Save a module's settings for this company. */
    public function settings(Request $request, string $company, string $module): JsonResponse
    {
        $this->company($company, Permissions::COMPANY_MANAGE);
        $d = $request->validate(['values' => ['required', 'array', 'max:50']]);
        /** @var array<string, mixed> $values */
        $values = $d['values'];

        return response()->json(['data' => $this->modules->saveSettings($company, $module, $values)]);
    }

    private function company(string $id, string $permission): void
    {
        Gate::authorize($permission, $id);
        Company::query()->active()->findOrFail($id);
    }
}
