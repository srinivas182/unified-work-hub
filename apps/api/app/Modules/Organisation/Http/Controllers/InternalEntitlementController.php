<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Services\PackageEntitlements;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** HQ sends a workspace's package: modules, limits and what is on sale (signed call from the control plane, Sprint 29A). */
final readonly class InternalEntitlementController
{
    public function __construct(private PackageEntitlements $entitlements, private TenantContextManager $tenancy) {}

    public function update(Request $request, string $group): JsonResponse
    {
        $d = $request->validate([
            'package' => ['required', 'array'], 'package.key' => ['required', 'string', 'max:60'], 'package.name' => ['required', 'string', 'max:80'],
            'modules' => ['present', 'array', 'max:100'], 'modules.*' => ['string', 'max:60'],
            'limits' => ['present', 'array'], 'limits.companies' => ['nullable', 'integer', 'min:1'], 'limits.people' => ['nullable', 'integer', 'min:1'], 'limits.ai_credits' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'status' => ['required', 'string', 'max:16'], 'trial_ends_on' => ['nullable', 'date'], 'trial_days' => ['required', 'integer', 'min:0', 'max:60'],
            'offers' => ['present', 'array', 'max:50'], 'offers.*.key' => ['required', 'string', 'max:60'], 'offers.*.name' => ['required', 'string', 'max:80'],
            'offers.*.modules' => ['present', 'array', 'max:100'], 'offers.*.modules.*' => ['string', 'max:60'],
        ]);
        $this->tenancy->run(new TenantContext($group), fn () => $this->entitlements->store([
            'package_key' => $d['package']['key'], 'package_name' => $d['package']['name'], 'modules' => array_values($d['modules']),
            'limits' => ['companies' => $d['limits']['companies'] ?? null, 'people' => $d['limits']['people'] ?? null]
                + (isset($d['limits']['ai_credits']) ? ['ai_credits' => (int) $d['limits']['ai_credits']] : []), 'status' => $d['status'],
            'trial_ends_on' => $d['trial_ends_on'] ?? null, 'trial_days' => (int) $d['trial_days'],
            'offers' => array_values(array_map(fn (array $o): array => ['key' => (string) $o['key'], 'name' => (string) $o['name'], 'modules' => array_values($o['modules'])], $d['offers'])),
        ]));

        return response()->json(['data' => ['status' => 'ok']]);
    }
}
