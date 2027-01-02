<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Permissions;
use App\Modules\Organisation\Services\AiCredits;
use App\Modules\Organisation\Services\AiUsageReport;
use App\Modules\Organisation\Services\Subscription;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The workspace's AI credits (R2, ADR-0168): everyone can see how many are
 * left (My Buddy shows it); owners buy more packs, paid through HQ billing.
 */
final readonly class AiCreditsController
{
    public function __construct(private AiCredits $credits) {}

    /** @response array{data: array{included: int|null, used: int, bought: int, left: int|null, resets_on: string, packs: list<array{credits: int, price_minor: int, total_minor: int}>, can_buy: bool}} */
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->credits->status() + ['can_buy' => Gate::allows(Permissions::GROUP_MANAGE)]]);
    }

    /**
     * Buy a pack: charged to the saved card, or returns where to pay.
     *
     * @response array{data: array{url?: string, done?: bool, message: string}}
     */
    public function buy(Request $request, Subscription $subscription): JsonResponse
    {
        Gate::authorize(Permissions::GROUP_MANAGE);
        $packs = array_map('intval', array_keys((array) config('uwh.ai.packs', [])));
        $data = $request->validate(['credits' => ['required', 'integer', 'in:'.implode(',', $packs)]]);

        return response()->json(['data' => $subscription->send('ai-credits', ['credits' => (int) $data['credits']])]);
    }

    /**
     * Who used AI credits and for what, at the person's level (group, company, department, or their own).
     *
     * @response array{data: array<string, mixed>}
     */
    public function usage(Request $request, AiUsageReport $report): JsonResponse
    {
        $f = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'company_id' => ['nullable', 'uuid'], 'department' => ['nullable', 'string', 'max:80'], 'user_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $report->show($f)]);
    }

    /** From HQ, signed: a paid pack's credits. */
    public function receive(Request $request, TenantContextManager $tenancy, string $group, string $reference): JsonResponse
    {
        $data = $request->validate(['credits' => ['required', 'integer', 'min:1', 'max:10000000']]);
        $tenancy->run(new TenantContext($group), fn () => $this->credits->receive($reference, (int) $data['credits']));

        return response()->json(['data' => ['status' => 'ok']]);
    }
}
