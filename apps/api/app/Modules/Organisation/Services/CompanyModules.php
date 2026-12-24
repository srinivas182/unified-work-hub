<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Organisation\Models\CompanyModule;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleManifest;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\ModuleSwitches;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * Settings → Modules (Sprint 26C, ADR-0065): what each module does and can
 * see, switching optional modules on or off per company without losing data,
 * and settings forms generated from each module's declared settings.
 */
final class CompanyModules implements ModuleSwitches
{
    /** @var array<string, array<string, CompanyModule>> company id => module key => row, for this request */
    private array $rows = [];

    public function __construct(private readonly ModuleRegistry $modules, private readonly AuditTrail $audit, private readonly AuthFactory $auth, private readonly PackageEntitlements $entitlements) {}

    public function isOn(string $moduleKey, string $companyId): bool
    {
        $m = $this->modules->get($moduleKey);
        if ($m === null || ! $m->canSwitchOff()) {
            return true;
        }
        // Not in the package: locked, whatever the switch says; its data stays (Sprint 29A).
        if (! $this->entitlements->allows($moduleKey)) {
            return false;
        }

        return $this->rowsFor($companyId)[$moduleKey]->enabled ?? $m->defaultOn;
    }

    public function offFor(array $companyIds): array
    {
        $out = [];
        foreach ($companyIds as $id) {
            $out[$id] = [];
            foreach ($this->modules->all() as $m) {
                if ($m->canSwitchOff() && ! $this->isOn($m->key, $id)) {
                    $out[$id][] = $m->key;
                }
            }
        }

        return $out;
    }

    public function settings(string $moduleKey, string $companyId): array
    {
        $m = $this->modules->get($moduleKey);

        return $m === null ? [] : $m->settingValues($this->rowsFor($companyId)[$moduleKey]->settings ?? []);
    }

    public function turnOn(string $moduleKey, string $companyId): array
    {
        $m = $this->manifest($moduleKey);
        if (! $m->canSwitchOff() || $this->isOn($moduleKey, $companyId) || ! $this->entitlements->allows($moduleKey)) {
            return [];
        }

        return [$m->name, ...$this->switch($companyId, $moduleKey, true)['also_on']];
    }

    /**
     * Every module a company sees in Settings → Modules.
     *
     * @return list<array<string, mixed>>
     */
    public function list(string $companyId): array
    {
        $mods = array_filter($this->modules->forRole(ModuleManifest::ROLE_CELL), static fn (ModuleManifest $m): bool => $m->key !== 'platform');
        usort($mods, static fn (ModuleManifest $a, ModuleManifest $b): int => [$a->core, $a->name] <=> [$b->core, $b->name]);

        return array_values(array_map(fn (ModuleManifest $m): array => $this->present($m, $companyId), $mods));
    }

    /**
     * Switches an optional module on or off. Switching on also switches on
     * what it needs; switching off is refused while a module that needs it is on.
     *
     * @return array{module: array<string, mixed>, also_on: list<string>}
     */
    public function switch(string $companyId, string $moduleKey, bool $on): array
    {
        $m = $this->manifest($moduleKey);
        if (! $m->canSwitchOff()) {
            throw new ProblemException(409, 'module-core', "{$m->name} is always on", 'Everything else is built on it.');
        }
        $alsoOn = [];
        if ($on && ($lock = $this->entitlements->locked()[$moduleKey] ?? null) !== null) {
            throw new ProblemException(403, 'module-locked', "{$m->name} isn’t in your package", $lock['package'] !== null
                ? "It’s in {$lock['package']}.".($lock['can_try'] ? " Try it free for {$lock['trial_days']} days." : '') : 'Ask us about a package that includes it.');
        }
        if ($on) {
            foreach ($this->modules->requires($moduleKey) as $needed) {
                if (! $this->isOn($needed, $companyId)) {
                    $this->store($companyId, $needed, ['enabled' => true]);
                    $alsoOn[] = $this->manifest($needed)->name;
                }
            }
        } else {
            $using = array_values(array_filter($this->modules->dependents($moduleKey), fn (string $k): bool => $this->isOn($k, $companyId)));
            if ($using !== []) {
                $names = implode(' and ', array_map(fn (string $k): string => $this->manifest($k)->name, $using));
                throw new ProblemException(409, 'module-needed', "{$names} ".(count($using) > 1 ? 'need' : 'needs')." {$m->name}", "Switch off {$names} first, then {$m->name}.");
            }
        }
        if ($this->isOn($moduleKey, $companyId) !== $on) {
            $row = $this->store($companyId, $moduleKey, ['enabled' => $on]);
            $this->audit->record($on ? 'organisation.module.switched_on' : 'organisation.module.switched_off', 'company_module', $row->id, $companyId,
                ['after' => ['module' => $m->name, 'also_on' => $alsoOn]]);
        }

        return ['module' => $this->present($m, $companyId), 'also_on' => $alsoOn];
    }

    /**
     * The owner tries a module the package doesn't include, free for the package's trial days, and it's switched on here.
     *
     * @return array{module: array<string, mixed>, also_on: list<string>, until: string}
     */
    public function tryModule(string $companyId, string $moduleKey): array
    {
        $m = $this->manifest($moduleKey);
        $until = $this->entitlements->startTrial($moduleKey);
        $this->audit->record('organisation.module.trial_started', 'company', $companyId, $companyId, ['after' => ['module' => $m->name, 'until' => $until]]);
        $this->rows = [];

        return $this->switch($companyId, $moduleKey, true) + ['until' => $until];
    }

    /**
     * Saves a module's settings; each value is checked against its field.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function saveSettings(string $companyId, string $moduleKey, array $values): array
    {
        $m = $this->manifest($moduleKey);
        $current = $this->settings($moduleKey, $companyId);
        $errors = [];
        foreach ($m->settings as $field) {
            if (! array_key_exists($field['key'], $values)) {
                continue;
            }
            $v = $values[$field['key']];
            if ($field['type'] === 'number' && is_string($v) && preg_match('/^-?\d+$/', $v) === 1) {
                $v = (int) $v;
            }
            if ($v === null) {
                $v = $field['default'];
            } elseif (! ModuleManifest::validSetting($field, $v)) {
                $errors["values.{$field['key']}"] = [self::why($field)];

                continue;
            }
            $current[$field['key']] = $v;
        }
        $unknown = array_diff(array_keys($values), array_column($m->settings, 'key'));
        foreach ($unknown as $key) {
            $errors["values.{$key}"] = ["{$m->name} has no setting called {$key}."];
        }
        if ($errors !== []) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', (string) array_values($errors)[0][0], ['errors' => $errors]);
        }
        $row = $this->store($companyId, $moduleKey, ['settings' => $current]);
        $this->audit->record('organisation.module.settings_changed', 'company_module', $row->id, $companyId, ['after' => ['module' => $m->name, ...$current]]);

        return $this->present($m, $companyId);
    }

    /** @return array<string, mixed> */
    private function present(ModuleManifest $m, string $companyId): array
    {
        $on = $this->isOn($m->key, $companyId);
        $lock = $m->canSwitchOff() ? ($this->entitlements->locked()[$m->key] ?? null) : null;

        return [
            'locked' => $lock,
            'key' => $m->key,
            'name' => $m->name,
            'summary' => $m->summary,
            'icon' => $m->icon,
            'core' => $m->core,
            'can_switch_off' => $m->canSwitchOff(),
            'on' => $on,
            'needs' => array_map(fn (string $k): array => ['key' => $k, 'name' => $this->manifest($k)->name, 'on' => $this->isOn($k, $companyId)], $m->dependsOn),
            'needed_by' => array_values(array_map(fn (string $k): string => $this->manifest($k)->name,
                array_filter($this->modules->dependents($m->key), fn (string $k): bool => $this->isOn($k, $companyId)))),
            'can_do' => array_values(array_map(static fn (array $d): array => ['label' => $d['label'], 'sensitive' => $d['sensitive']], $m->permissionDetails)),
            'stores' => $m->stores,
            'uses' => $m->uses,
            'settings' => array_map(static fn (array $f): array => [...$f], $m->settings),
            'values' => (object) $this->settings($m->key, $companyId),
        ];
    }

    /** @param array{key: string, label: string, type: string, default: mixed, help: string|null, options: list<array{value: string, label: string}>, min: int|null, max: int|null} $field */
    private static function why(array $field): string
    {
        return match ($field['type']) {
            'boolean' => "{$field['label']}: choose yes or no.",
            'number' => "{$field['label']}: a whole number".($field['min'] !== null && $field['max'] !== null ? " from {$field['min']} to {$field['max']}" : '').'.',
            'choice' => "{$field['label']}: choose one of the options.",
            default => "{$field['label']}: ".($field['max'] ?? 500).' characters at most.',
        };
    }

    private function manifest(string $key): ModuleManifest
    {
        return $this->modules->get($key) ?? throw new ProblemException(404, 'not-found', 'No such module', "There's no module called {$key}.");
    }

    /** @param array<string, mixed> $changes */
    private function store(string $companyId, string $moduleKey, array $changes): CompanyModule
    {
        $row = CompanyModule::query()->firstOrNew(['company_id' => $companyId, 'module_key' => $moduleKey], ['enabled' => true, 'settings' => []]);
        $row->forceFill([...$changes, 'changed_by' => $this->auth->guard()->id()])->save();
        $this->rows[$companyId][$moduleKey] = $row;

        return $row;
    }

    /** @return array<string, CompanyModule> */
    private function rowsFor(string $companyId): array
    {
        return $this->rows[$companyId] ??= CompanyModule::query()->where('company_id', $companyId)->get()->keyBy('module_key')->all();
    }
}
