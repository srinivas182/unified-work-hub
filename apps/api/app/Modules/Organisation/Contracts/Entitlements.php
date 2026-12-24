<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Contracts;

use App\Support\Http\ProblemException;

/**
 * What the workspace's package allows (Sprint 29A, ADR-0074): one check for
 * modules and limits. HQ sends the package; no package means everything.
 */
interface Entitlements
{
    /** Whether an optional module is in the package (or being tried). */
    public function allows(string $moduleKey): bool;

    /** @throws ProblemException when adding one more would go over the package's limit */
    public function assertWithin(string $limit, int $wanted): void;

    /**
     * Optional modules the package doesn't include, with the package that does.
     *
     * @return array<string, array{package: string|null, trial_days: int, can_try: bool}>
     */
    public function locked(): array;

    /**
     * The workspace's free trial while it lasts (Sprint 29B), else null.
     *
     * @return array{package: string, ends_on: string, days_left: int}|null
     */
    public function trial(): ?array;

    /** The package's status as HQ sent it: trial, active, past_due or cancelled; null without a package (Sprint 29C). */
    public function status(): ?string;
}
