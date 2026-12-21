<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Services\CompanyService;
use App\Support\Auth\Abilities;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class GroupController
{
    /** Rename the group (group owners and admins). */
    public function update(Request $request, CompanyService $companies): JsonResponse
    {
        Gate::authorize(Abilities::MANAGE_GROUP);
        $request->validate(['name' => ['required', 'string', 'min:2', 'max:120']]);
        $companies->renameGroup($request->string('name')->trim()->value());

        return response()->json(['data' => ['name' => $request->string('name')->trim()->value()]]);
    }
}
