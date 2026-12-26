<?php

declare(strict_types=1);

namespace App\Support\Insights;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * The numbers at the top of a module's main page (Sprint 53, ADR-0146): a few KPIs, a
 * weekly trend and a breakdown, counted under the person's own access (and row-level
 * security). Modules tag their insight with "uwh.insights" in their service provider.
 *
 * @phpstan-type Kpi array{key: string, label: string, value: int|float|null, format: string, tone: string, hint: string|null, link: string|null}
 * @phpstan-type Insights array{kpis: list<Kpi>, series: array{title: string, unit: string, points: list<array{key: string, value: int|float}>}|null, breakdown: array{title: string, format?: string, items: list<array{label: string, value: int|float}>}|null}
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
