<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Contracts\Organisations;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class WorkspaceController
{
    /**
     * Workspace for this web address.
     *
     * Public details shown on the sign-in page. Company names are only shown
     * to signed-in people.
     *
     * @unauthenticated
     *
     * @response array{data: array{name: string, slug: string}}
     */
    public function show(Organisations $organisations): JsonResponse
    {
        $group = $organisations->currentGroup() ?? throw new NotFoundHttpException;

        return response()->json(['data' => ['name' => $group->name, 'slug' => $group->slug]]);
    }
}
