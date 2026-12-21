<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Http\Controllers;

use App\Modules\ControlPlane\Services\Directory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Internal API for cells (signed requests, `/internal/v1`). */
final readonly class DirectoryController
{
    public function __construct(private Directory $directory) {}

    /** A cell reports a group and its web addresses. */
    public function syncGroup(Request $request, string $group): JsonResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:63'],
            'status' => ['required', 'in:trial,active,suspended,quarantined'],
            'hosts' => ['required', 'array', 'min:1', 'max:50'],
            'hosts.*.host' => ['required', 'string', 'max:253'],
            'hosts.*.is_primary' => ['required', 'boolean'],
        ]);

        /** @var list<array{host: string, is_primary: bool}> $hosts */
        $hosts = $data['hosts'];
        $this->directory->syncGroup((string) $request->attributes->get('uwh.key_id'), $group, $data['slug'], $data['status'], $hosts);

        return response()->json(['status' => 'synced']);
    }

    /** A cell adds or removes people for the workspace finder. */
    public function syncPeople(Request $request, string $group): JsonResponse
    {
        $data = $request->validate([
            'add' => ['present', 'array', 'max:500'],
            'add.*' => ['string', 'max:254'],
            'remove' => ['present', 'array', 'max:500'],
            'remove.*' => ['string', 'max:254'],
        ]);

        /** @var list<string> $add */
        $add = array_values($data['add']);
        /** @var list<string> $remove */
        $remove = array_values($data['remove']);
        $this->directory->syncPeople((string) $request->attributes->get('uwh.key_id'), $group, $add, $remove);

        return response()->json(['status' => 'synced']);
    }
}
