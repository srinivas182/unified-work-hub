<?php

declare(strict_types=1);

namespace App\Modules\Home\Http\Controllers;

use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use App\Support\Modules\ModuleSwitches;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The KPIs at the top of a module's main page (Sprint 53, ADR-0146). */
final readonly class InsightsController
{
    public function __construct(private Container $app, private ModuleSwitches $modules, private Organisations $organisations, private TenantContextManager $tenancy) {}

    public function show(Request $request, string $module): JsonResponse
    {
        $d = $request->validate(['company_id' => ['nullable', 'uuid']]);
        $companyId = isset($d['company_id']) ? (string) $d['company_id'] : null;
        /** @var iterable<ModuleInsight> $insights */
        $insights = $this->app->tagged(ModuleInsight::TAG);
        foreach ($insights as $insight) {
            if ($insight->module() === $module) {
                if ($companyId !== null && ! $this->modules->isOn($insight->switchKey(), $companyId)) {
                    throw new ProblemException(404, 'not-found', 'Not found', 'This module is switched off for the company.');
                }

                return response()->json(['data' => Insight::reword(Insight::decorate($insight->insights($companyId)), $this->terms($companyId))]);
            }
        }

        throw new ProblemException(404, 'not-found', 'Not found', 'No numbers for this module yet.');
    }

    /**
     * The company's words; across several companies, their words only when
     * they all agree (an IT company and a law firm together keep "jobs").
     *
     * @return array<string, string>
     */
    private function terms(?string $companyId): array
    {
        $ids = $companyId !== null ? [$companyId] : ($this->tenancy->current()->companyIds ?? []);
        $sets = array_map(fn (string $id): array => $this->organisations->wording($id), array_values(array_unique($ids)));
        if ($sets === []) {
            return [];
        }
        $agreed = array_shift($sets);
        foreach ($sets as $set) {
            $agreed = array_intersect_assoc($agreed, $set);
        }

        return $agreed;
    }
}
