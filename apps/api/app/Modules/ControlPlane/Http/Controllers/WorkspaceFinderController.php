<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Http\Controllers;

use App\Modules\ControlPlane\Services\WorkspaceFinder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceFinderController
{
    /**
     * Find my workspace.
     *
     * Emails the web addresses of your workspaces. Always answers the same way.
     *
     * @unauthenticated
     *
     * @response 202 array{status: 'check_email'}
     */
    public function __invoke(Request $request, WorkspaceFinder $finder): JsonResponse
    {
        $request->validate(['identifier' => ['required', 'string', 'max:254']]);
        $finder->find($request->string('identifier')->value());

        return response()->json(['status' => 'check_email'], 202);
    }
}
