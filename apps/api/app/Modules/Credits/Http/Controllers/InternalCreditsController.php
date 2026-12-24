<?php

declare(strict_types=1);

namespace App\Modules\Credits\Http\Controllers;

use App\Modules\Credits\Services\Credits;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** HQ confirms a paid WhatsApp credit top-up (signed call from the control plane, Sprint 29D). */
final readonly class InternalCreditsController
{
    public function __construct(private Credits $credits, private TenantContextManager $tenancy, private Organisations $organisations) {}

    public function topUp(Request $request, string $group, string $reference): JsonResponse
    {
        $d = $request->validate(['split' => ['required', 'array', 'min:1', 'max:100'], 'split.*' => ['integer', 'min:1', 'max:10000000']]);
        $companies = $this->tenancy->run(new TenantContext($group), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($group, $companies), fn () => $this->credits->receive($reference, (array) $d['split']));

        return response()->json(['data' => ['status' => 'ok']]);
    }
}
