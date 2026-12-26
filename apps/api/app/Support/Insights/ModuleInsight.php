<?php

declare(strict_types=1);

namespace App\Support\Insights;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * The numbers at the top of a module's main page (Sprint 53, ADR-0146): a few KPIs, a
 * weekly trend and a breakdown, counted under the person's own access (and row-level
 * security). Modules tag their insight with "uwh.insights" in their service provider.
 *
 * @phpstan-type Kpi array{key: string, label: string, value: int|float|null, format: string, tone: string, hint: string|null, link: string|null, spark?: list<int|float>, delta?: int|null, target?: int|float}
 * @phpstan-type Item array{label: string, value: int|float, tone?: string}
 * @phpstan-type Insights array{kpis: list<Kpi>, series: array{title: string, unit: string, kind?: string, kpi?: string, points: list<array{key: string, value: int|float}>}|null, breakdown: array{title: string, format?: string, kind?: string, people?: bool, items: list<Item>}|null, timeline?: array{title: string, items: list<array{date: string, label: string, tone: string}>}|null, heatmap?: array{title: string, rows: list<string>, cols: list<string>, values: list<list<int>>}|null}
 *
 * Visual hints (Sprint 53H): a KPI with `spark` gets a small trend line and the change
 * (`delta`, percent) against last week (a series naming its `kpi` gives that tile its trend); a percent KPI is drawn as a meter, with `target`
 * marked. A series of `kind` "line" is drawn as a line (money over time). A breakdown's
 * `kind` picks bars (default), "segments" (one whole in parts), "funnel" (steps in order),
 * "ranked" (people, with faces when `people`) or "meters" (each item a share of 100).
 */
interface ModuleInsight
{
    public const TAG = 'uwh.insights';

    /** The page's key in `GET insights/{key}`, for example `quotes`. */
    public function module(): string;

    /** The module.json key that switches this page on or off, for example `billing` (Sprint 53B). */
    public function switchKey(): string;

    /**
     * @return Insights
     *
     * @throws AuthorizationException when the person can't see the module
     */
    public function insights(?string $companyId): array;
}
