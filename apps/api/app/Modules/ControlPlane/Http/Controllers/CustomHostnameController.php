<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Http\Controllers;

use App\Modules\ControlPlane\Services\CustomHostnames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Internal API for cells: customers' own domains (ADR-0018). */
final readonly class CustomHostnameController
{
    public function __construct(private CustomHostnames $hostnames) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/'],
            'group_id' => ['required', 'uuid'],
        ]);

        $hostname = $this->hostnames->create(self::cell($request), $data['group_id'], $data['host']);

        return response()->json($hostname->toState(), 201);
    }

    public function show(Request $request, string $host): JsonResponse
    {
        return response()->json($this->hostnames->refresh(self::cell($request), strtolower($host))->toState());
    }

    public function destroy(Request $request, string $host): JsonResponse
    {
        $this->hostnames->delete(self::cell($request), strtolower($host));

        return response()->json(['status' => 'removed']);
    }

    private static function cell(Request $request): string
    {
        return (string) $request->attributes->get('uwh.key_id');
    }
}
