<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Presenters\AccountPresenter;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Organisation\Contracts\Organisations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MeController
{
    /**
     * The signed-in person.
     *
     * Their account, this workspace, and their roles in it.
     */
    public function show(Request $request, Organisations $organisations): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $group = $organisations->currentGroup();

        $memberships = Membership::query()->active()->where('user_id', $user->id)->get()
            ->map(fn (Membership $m): array => ['company_id' => $m->company_id, 'role' => $m->role])
            ->values()->all();

        return response()->json(['data' => [
            'user' => AccountPresenter::user($user),
            'workspace' => $group === null ? null : [
                'name' => $group->name,
                'host' => $group->primaryHost,
                'companies' => collect($group->companies)->map(fn (string $name, string $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            ],
            'memberships' => $memberships,
        ]]);
    }
}
