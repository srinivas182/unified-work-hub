<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Http\Presenters\CompanyPresenter;
use App\Modules\Organisation\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class WorkspaceController
{
    /**
     * Workspace for this web address.
     *
     * Public details for the sign-in page: the workspace name and the branding
     * of the company this address belongs to (the group's first company on
     * the group's own address).
     *
     * @unauthenticated
     */
    public function show(Request $request, Organisations $organisations, CompanyPresenter $presenter): JsonResponse
    {
        $group = $organisations->currentGroup() ?? throw new NotFoundHttpException;
        $companyId = $request->attributes->get('uwh.company_id');

        $company = is_string($companyId)
            ? Company::query()->active()->find($companyId)
            : Company::query()->active()->oldest()->first();

        return response()->json(['data' => [
            'name' => $group->name,
            'slug' => $group->slug,
            // Paused by HQ: the sign-in page explains instead of showing the form.
            'suspended' => (bool) $request->attributes->get('uwh.workspace_suspended', false),
            'company' => $company === null ? null : $presenter->branding($company),
        ]]);
    }
}
