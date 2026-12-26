<?php

declare(strict_types=1);

namespace App\Modules\Setup\Http\Controllers;

use App\Modules\Setup\Services\SetupBundles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Settings → Copy set-up: download a workspace's set-up and add it to another (Sprint 48A, ADR-0139). */
final readonly class SetupBundleController
{
    public function __construct(private SetupBundles $bundles) {}

    public function export(): JsonResponse
    {
        $bundle = $this->bundles->export();
        $name = 'setup-'.now()->format('Y-m-d').'.json';

        return response()->json($bundle, 200, ['Content-Disposition' => 'attachment; filename="'.$name.'"'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['bundle' => ['required', 'array']]);

        /** @var array<string, mixed> $bundle */
        $bundle = $data['bundle'];

        return response()->json(['data' => $this->bundles->preview($bundle)]);
    }

    public function apply(Request $request): JsonResponse
    {
        $data = $request->validate([
            'bundle' => ['required', 'array'],
            'companies' => ['required', 'array', 'max:50'],
            'companies.*' => ['nullable', 'uuid'],
        ]);
        /** @var array<string, mixed> $bundle */
        $bundle = $data['bundle'];
        /** @var array<string, string|null> $map */
        $map = $data['companies'];

        return response()->json(['data' => $this->bundles->apply($bundle, $map)]);
    }
}
