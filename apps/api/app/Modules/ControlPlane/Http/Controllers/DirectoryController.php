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
            'name' => ['sometimes', 'string', 'max:120'],
            'companies' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'referral_code' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z0-9-]{4,16}$/'],
        ]);

        /** @var list<array{host: string, is_primary: bool}> $hosts */
        $hosts = $data['hosts'];
        $this->directory->syncGroup((string) $request->attributes->get('uwh.key_id'), $group, $data['slug'], $data['status'], $hosts,
            isset($data['name']) ? (string) $data['name'] : null, isset($data['companies']) ? (int) $data['companies'] : null,
            isset($data['referral_code']) ? (string) $data['referral_code'] : null);

        return response()->json(['status' => 'synced']);
    }

    /** A cell reports seat counts (people with a paid role, and free guests). */
    public function syncUsage(Request $request, string $group): JsonResponse
    {
        $data = $request->validate([
            'paid_seats' => ['required', 'integer', 'min:0', 'max:1000000'],
            'guests' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);
        $this->directory->syncUsage((string) $request->attributes->get('uwh.key_id'), $group, (int) $data['paid_seats'], (int) $data['guests']);

        return response()->json(['status' => 'synced']);
    }

    /** A workspace went live (Sprint 49A). */
    public function syncLive(Request $request, string $group): JsonResponse
    {
        $this->directory->syncLive((string) $request->attributes->get('uwh.key_id'), $group);

        return response()->json(['stage' => 'live']);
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
