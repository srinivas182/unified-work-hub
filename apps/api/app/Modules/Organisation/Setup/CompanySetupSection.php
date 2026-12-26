<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Setup;

use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Services\CompanyModules;
use App\Support\Modules\ModuleManifest;
use App\Support\Modules\ModuleRegistry;
use App\Support\Setup\SetupRefs;
use App\Support\Setup\SetupSection;

/** Copying a company's colour, words and modules (Sprint 48A, ADR-0139). Logos and names stay with each workspace. */
final readonly class CompanySetupSection implements SetupSection
{
    public function __construct(private CompanyModules $modules, private ModuleRegistry $registry) {}

    public function key(): string
    {
        return 'companies';
    }

    public function label(): string
    {
        return 'Colours, words and modules';
    }

    public function export(array $refs): array
    {
        $optional = array_values(array_map(fn (ModuleManifest $m): string => $m->key,
            array_filter($this->registry->forRole(ModuleManifest::ROLE_CELL), fn (ModuleManifest $m): bool => $m->canSwitchOff())));
        $items = [];
        foreach (Company::query()->whereIn('id', array_keys($refs))->orderBy('created_at')->get() as $company) {
            $items[] = ['company' => '@company:'.$refs[$company->id], 'brand_color' => $company->brand_color, 'wording' => $company->wording,
                'modules' => array_values(array_filter($optional, fn (string $k): bool => $this->modules->isOn($k, $company->id)))];
        }

        return $items;
    }

    public function describe(array $items): array
    {
        return array_map(fn (array $i): string => sprintf('%d modules on, %d words changed%s', count((array) ($i['modules'] ?? [])), count((array) ($i['wording'] ?? [])),
            is_string($i['brand_color'] ?? null) ? ', colour '.$i['brand_color'] : ''), $items);
    }

    public function import(array $items): array
    {
        $added = $skipped = 0;
        $notes = [];
        foreach ($items as $item) {
            $company = is_string($item['company'] ?? null) ? Company::query()->find($item['company']) : null;
            if ($company === null) {
                $skipped++;

                continue;
            }
            $color = SetupRefs::text($item, 'brand_color', 7);
            $wording = array_filter((array) ($item['wording'] ?? []), fn (mixed $v, mixed $k): bool => is_string($k) && is_string($v) && mb_strlen($k) <= 40 && mb_strlen($v) <= 60, ARRAY_FILTER_USE_BOTH);
            $company->forceFill([
                'brand_color' => $color !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : $company->brand_color,
                'wording' => array_slice($wording, 0, 50, true) + $company->wording,
            ])->save();
            foreach ((array) ($item['modules'] ?? []) as $key) {
                if (is_string($key) && $this->registry->has($key)) {
                    $this->modules->turnOn($key, $company->id);
                }
            }
            $locked = array_filter((array) ($item['modules'] ?? []), fn (mixed $k): bool => is_string($k) && $this->registry->has($k) && ! $this->modules->isOn($k, $company->id));
            if ($locked !== []) {
                $notes[] = "{$company->name}: ".count($locked).' modules aren’t in this workspace’s package, so they stayed off.';
            }
            $added++;
        }

        return ['added' => $added, 'skipped' => $skipped, 'notes' => $notes];
    }
}
