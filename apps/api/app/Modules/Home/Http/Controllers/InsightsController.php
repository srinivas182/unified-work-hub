<?php

declare(strict_types=1);

namespace App\Modules\Home\Http\Controllers;

use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use App\Support\Modules\ModuleSwitches;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The KPIs at the top of a module's main page (Sprint 53, ADR-0146). */
final readonly class InsightsController
{
    public function __construct(private Container $app, private ModuleSwitches $modules) {}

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

                return response()->json(['data' => Insight::decorate($insight->insights($companyId))]);
            }
        }

        throw new ProblemException(404, 'not-found', 'Not found', 'No numbers for this module yet.');
    }
}
