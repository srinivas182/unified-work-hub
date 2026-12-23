<?php

declare(strict_types=1);

namespace App\Support\Modules;

/**
 * Which optional modules a company has switched on, and their settings
 * (Sprint 26C, ADR-0065). Core modules are always on. Optional modules are on
 * until an owner switches them off; switching off hides and blocks the module
 * for that company but keeps its data.
 */
interface ModuleSwitches
{
    public function isOn(string $moduleKey, string $companyId): bool;

    /**
     * Optional modules switched off, per company.
     *
     * @param  list<string>  $companyIds
     * @return array<string, list<string>> company id => module keys
     */
    public function offFor(array $companyIds): array;

    /**
     * The company's settings for a module (stored values, or the defaults).
     *
     * @return array<string, bool|int|string|null>
     */
    public function settings(string $moduleKey, string $companyId): array;

    /**
     * Switches an optional module on (and what it needs) for a company, e.g.
     * when an industry pack is applied (Sprint 27B). Returns the names switched on.
     *
     * @return list<string>
     */
    public function turnOn(string $moduleKey, string $companyId): array;
}
