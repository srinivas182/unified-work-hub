<?php

declare(strict_types=1);

namespace App\Support\Modules;

use InvalidArgumentException;

/**
 * A module's declaration, read from `app/Modules/{Module}/module.json` (ADR-0003).
 *
 * The manifest is the contract between a module and the platform: what it is,
 * what it registers, which permissions it defines, and which domain events it
 * publishes and consumes. HQ uses the same data to enable modules per package.
 */
final readonly class ModuleManifest
{
    /**
     * @param  list<string>  $providers  Fully qualified service provider classes.
     * @param  list<string>  $permissions  Permission strings in `module.resource.action` form.
     * @param  list<string>  $publishes  Domain event class names this module emits.
     * @param  list<string>  $consumes  Domain event class names this module listens to.
     * @param  list<string>  $roles  Deployment roles that load this module (`cell`, `control-plane`).
     * @param  array<string, array{label: string, scope: 'group'|'company', sensitive: bool}>  $permissionDetails  Plain-language label and scope per permission.
     * @param  array<string, list<string>>  $roleDefaults  Permissions this module gives each system role, keyed by role key (ADR-0020).
     * @param  array<string, string>  $auditEvents  Audit log actions this module records, with plain-language labels.
     * @param  list<array{key: string, label: string, route: string, permission: string|null}>  $actions  What a person (or the My Buddy assistant, Sprint 47B) can ask this module to do: one API route each, run with the person's own permissions.
     * @param  list<string>  $dependsOn  Module keys that must be on for this one to work (ADR-0065).
     * @param  list<array{what: string, personal: bool}>  $stores  What the module keeps, in plain words, and whether it is personal information (POPIA).
     * @param  list<string>  $uses  What it reads from other modules, in plain words.
     * @param  list<array{key: string, label: string, type: 'boolean'|'number'|'text'|'choice', default: bool|int|string|null, help: string|null, options: list<array{value: string, label: string}>, min: int|null, max: int|null}>  $settings  Company settings; the screen is generated from these.
     * @param  array<string, array{label: string, routes: list<string>}>  $publicApi  What a partner's API key may reach (Sprint 45B, ADR-0128): scope => plain label and the route names it opens.
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $description,
        public string $version,
        public bool $core,
        public string $path,
        public array $providers = [],
        public array $permissions = [],
        public array $publishes = [],
        public array $consumes = [],
        public array $roles = [self::ROLE_CELL],
        public array $permissionDetails = [],
        public array $roleDefaults = [],
        public array $auditEvents = [],
        public array $actions = [],
        public string $summary = '',
        public string $icon = 'box',
        public array $dependsOn = [],
        public array $stores = [],
        public array $uses = [],
        public array $settings = [],
        public bool $defaultOn = true,
        public array $publicApi = [],
    ) {}

    /** The only manifest version (frozen in Sprint 26C, ADR-0065). */
    public const MANIFEST_VERSION = 1;

    public const SETTING_TYPES = ['boolean', 'number', 'text', 'choice'];

    /** Core modules are always on; the rest can be switched off per company without losing data. */
    public function canSwitchOff(): bool
    {
        return ! $this->core;
    }

    /**
     * A company's settings for this module: stored values that are still
     * valid, otherwise the defaults.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, bool|int|string|null>
     */
    public function settingValues(array $stored): array
    {
        $out = [];
        foreach ($this->settings as $field) {
            $value = $stored[$field['key']] ?? null;
            $out[$field['key']] = $value !== null && self::validSetting($field, $value) ? $value : $field['default'];
        }

        return $out;
    }

    /**
     * Checks a value against a setting field.
     *
     * @param  array{key: string, label: string, type: string, default: mixed, help: string|null, options: list<array{value: string, label: string}>, min: int|null, max: int|null}  $field
     */
    public static function validSetting(array $field, mixed $value): bool
    {
        return match ($field['type']) {
            'boolean' => is_bool($value),
            'number' => is_int($value) && ($field['min'] === null || $value >= $field['min']) && ($field['max'] === null || $value <= $field['max']),
            'text' => is_string($value) && mb_strlen($value) <= ($field['max'] ?? 500),
            'choice' => is_string($value) && in_array($value, array_column($field['options'], 'value'), true),
            default => false,
        };
    }

    public const ROLE_CELL = 'cell';

    public const ROLE_CONTROL_PLANE = 'control-plane';

    public const ROLES = [self::ROLE_CELL, self::ROLE_CONTROL_PLANE];

    public function runsIn(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    /**
     * Builds a manifest from decoded JSON, validating required fields.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, string $path): self
    {
        foreach (['key', 'name', 'version'] as $field) {
            if (! isset($data[$field]) || ! is_string($data[$field]) || $data[$field] === '') {
                throw new InvalidArgumentException("Module manifest at {$path} is missing \"{$field}\".");
            }
        }

        if (preg_match('/^[a-z][a-z0-9-]*$/', $data['key']) !== 1) {
            throw new InvalidArgumentException("Module key \"{$data['key']}\" must be lowercase kebab-case.");
        }

        $permissions = self::stringList($data, 'permissions', $path);
        foreach ($permissions as $permission) {
            if (preg_match('/^[a-z][a-z0-9-]*\.[a-z][a-z0-9_-]*\.[a-z][a-z0-9_-]*$/', $permission) !== 1) {
                throw new InvalidArgumentException("Permission \"{$permission}\" in {$path} must be module.resource.action.");
            }
            if (! str_starts_with($permission, $data['key'].'.')) {
                throw new InvalidArgumentException("Permission \"{$permission}\" must start with the module key \"{$data['key']}\".");
            }
        }

        $details = [];
        $rawDetails = $data['permission_details'] ?? [];
        if (! is_array($rawDetails)) {
            throw new InvalidArgumentException("\"permission_details\" in {$path} must be an object.");
        }
        foreach ($permissions as $permission) {
            $d = is_array($rawDetails[$permission] ?? null) ? $rawDetails[$permission] : [];
            $scope = ($d['scope'] ?? 'company') === 'group' ? 'group' : 'company';
            $details[$permission] = [
                'label' => is_string($d['label'] ?? null) ? $d['label'] : $permission,
                'scope' => $scope,
                'sensitive' => (bool) ($d['sensitive'] ?? false),
            ];
        }
        foreach (array_keys($rawDetails) as $key) {
            if (! in_array($key, $permissions, true)) {
                throw new InvalidArgumentException("permission_details in {$path} describes unknown permission \"{$key}\".");
            }
        }

        $roleDefaults = [];
        $rawDefaults = $data['role_defaults'] ?? [];
        if (! is_array($rawDefaults)) {
            throw new InvalidArgumentException("\"role_defaults\" in {$path} must be an object.");
        }
        foreach ($rawDefaults as $roleKey => $granted) {
            if (! is_string($roleKey) || ! is_array($granted)) {
                throw new InvalidArgumentException("\"role_defaults\" in {$path} must map role keys to lists.");
            }
            $list = [];
            foreach ($granted as $permission) {
                if ($permission === '*') {
                    array_push($list, ...$permissions);

                    continue;
                }
                if (! is_string($permission) || ! in_array($permission, $permissions, true)) {
                    throw new InvalidArgumentException("role_defaults.{$roleKey} in {$path} lists a permission the module does not declare.");
                }
                $list[] = $permission;
            }
            $roleDefaults[$roleKey] = array_values(array_unique($list));
        }

        $auditEvents = [];
        foreach ((is_array($data['audit_events'] ?? null) ? $data['audit_events'] : []) as $action => $label) {
            if (! is_string($action) || ! is_string($label) || ! str_starts_with($action, $data['key'].'.')) {
                throw new InvalidArgumentException("audit_events in {$path} must map \"{$data['key']}.…\" actions to labels.");
            }
            $auditEvents[$action] = $label;
        }

        $actions = [];
        foreach ((is_array($data['actions'] ?? null) ? $data['actions'] : []) as $action) {
            $permission = is_array($action) ? ($action['permission'] ?? null) : null;
            if (! is_array($action) || ! is_string($action['key'] ?? null) || ! str_starts_with($action['key'], $data['key'].'.')
                || ! is_string($action['label'] ?? null) || ! is_string($action['route'] ?? null)
                || ($permission !== null && (! is_string($permission) || ! in_array($permission, $permissions, true)))) {
                throw new InvalidArgumentException("actions in {$path} need a \"{$data['key']}.…\" key, a label, a route name and one of the module's permissions (or none).");
            }
            $actions[] = ['key' => $action['key'], 'label' => $action['label'], 'route' => $action['route'], 'permission' => $permission];
        }

        $roles = array_key_exists('roles', $data) ? self::stringList($data, 'roles', $path) : [self::ROLE_CELL];
        if ($roles === [] || array_diff($roles, self::ROLES) !== []) {
            throw new InvalidArgumentException('"roles" in '.$path.' must list one or more of: '.implode(', ', self::ROLES).'.');
        }

        if (($data['manifest'] ?? self::MANIFEST_VERSION) !== self::MANIFEST_VERSION) {
            throw new InvalidArgumentException("Module manifest at {$path} must be version ".self::MANIFEST_VERSION.'.');
        }
        foreach (['summary', 'icon'] as $field) {
            if (! isset($data[$field]) || ! is_string($data[$field]) || trim($data[$field]) === '') {
                throw new InvalidArgumentException("Module manifest at {$path} needs a \"{$field}\" (shown to owners in Settings → Modules).");
            }
        }
        if (mb_strlen($data['summary']) > 160) {
            throw new InvalidArgumentException("\"summary\" in {$path} must be one short sentence (160 characters at most).");
        }
        $stores = [];
        $rawStores = $data['stores'] ?? null;
        if (! is_array($rawStores)) {
            throw new InvalidArgumentException("\"stores\" in {$path} must list what the module keeps (an empty list if nothing).");
        }
        foreach ($rawStores as $item) {
            if (! is_array($item) || ! is_string($item['what'] ?? null) || trim($item['what']) === '') {
                throw new InvalidArgumentException("Each item in \"stores\" in {$path} needs \"what\" in plain words.");
            }
            $stores[] = ['what' => $item['what'], 'personal' => (bool) ($item['personal'] ?? false)];
        }
        $dependsOn = self::stringList($data, 'depends_on', $path);
        if (in_array($data['key'], $dependsOn, true)) {
            throw new InvalidArgumentException("Module \"{$data['key']}\" can't depend on itself.");
        }

        return new self(
            key: $data['key'],
            name: $data['name'],
            description: is_string($data['description'] ?? null) ? $data['description'] : '',
            version: $data['version'],
            core: (bool) ($data['core'] ?? false),
            path: $path,
            providers: self::stringList($data, 'providers', $path),
            permissions: $permissions,
            publishes: self::stringList($data, 'publishes', $path),
            consumes: self::stringList($data, 'consumes', $path),
            roles: $roles,
            permissionDetails: $details,
            roleDefaults: $roleDefaults,
            auditEvents: $auditEvents,
            actions: $actions,
            summary: trim($data['summary']),
            icon: trim($data['icon']),
            dependsOn: $dependsOn,
            stores: $stores,
            uses: self::stringList($data, 'uses', $path),
            settings: self::settingsFrom($data, $path),
            // Sprint 27B: an industry module (such as Construction site) can start switched off.
            defaultOn: (bool) ($data['core'] ?? false) || (bool) ($data['default_on'] ?? true),
            publicApi: self::publicApiFrom($data, $path),
        );
    }

    /**
     * The optional "public_api" field (Sprint 45B, ADR-0128): scopes named
     * "<module>.<word>", each with a plain label and the API route names it opens.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array{label: string, routes: list<string>}>
     */
    private static function publicApiFrom(array $data, string $path): array
    {
        $raw = $data['public_api'] ?? [];
        if (! is_array($raw)) {
            throw new InvalidArgumentException("\"public_api\" in {$path} must map scopes to a label and routes.");
        }
        $out = [];
        foreach ($raw as $scope => $def) {
            $routes = is_array($def) && is_array($def['routes'] ?? null) ? $def['routes'] : null;
            if (! is_string($scope) || preg_match('/^'.preg_quote((string) $data['key'], '/').'\.[a-z]+$/', $scope) !== 1 || ! is_array($def)
                || ! is_string($def['label'] ?? null) || trim($def['label']) === '' || $routes === null || $routes === []) {
                throw new InvalidArgumentException("public_api in {$path} needs \"{$data['key']}.<word>\" scopes, each with a label and a list of route names.");
            }
            $names = [];
            foreach ($routes as $route) {
                if (! is_string($route) || ! str_starts_with($route, 'api.v1.')) {
                    throw new InvalidArgumentException("public_api routes in {$path} must be API route names (api.v1.…).");
                }
                $names[] = $route;
            }
            $out[$scope] = ['label' => trim($def['label']), 'routes' => $names];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{key: string, label: string, type: 'boolean'|'number'|'text'|'choice', default: bool|int|string|null, help: string|null, options: list<array{value: string, label: string}>, min: int|null, max: int|null}>
     */
    private static function settingsFrom(array $data, string $path): array
    {
        $raw = $data['settings'] ?? [];
        if (! is_array($raw)) {
            throw new InvalidArgumentException("\"settings\" in {$path} must be a list.");
        }
        $out = [];
        $keys = [];
        foreach ($raw as $f) {
            $type = is_array($f) ? ($f['type'] ?? null) : null;
            if (! is_array($f) || ! is_string($f['key'] ?? null) || preg_match('/^[a-z][a-z0-9_]*$/', $f['key']) !== 1
                || ! is_string($f['label'] ?? null) || ! is_string($type) || ! in_array($type, self::SETTING_TYPES, true) || in_array($f['key'], $keys, true)) {
                throw new InvalidArgumentException("Each setting in {$path} needs a unique snake_case \"key\", a \"label\" and a \"type\" (".implode(', ', self::SETTING_TYPES).').');
            }
            $options = [];
            foreach (is_array($f['options'] ?? null) ? $f['options'] : [] as $o) {
                if (! is_array($o) || ! is_string($o['value'] ?? null) || ! is_string($o['label'] ?? null)) {
                    throw new InvalidArgumentException("Options for setting \"{$f['key']}\" in {$path} need a value and a label.");
                }
                $options[] = ['value' => $o['value'], 'label' => $o['label']];
            }
            if ($type === 'choice' && $options === []) {
                throw new InvalidArgumentException("Setting \"{$f['key']}\" in {$path} is a choice with no options.");
            }
            $field = ['key' => $f['key'], 'label' => $f['label'], 'type' => $type, 'default' => null,
                'help' => is_string($f['help'] ?? null) ? $f['help'] : null, 'options' => $options,
                'min' => is_int($f['min'] ?? null) ? $f['min'] : null, 'max' => is_int($f['max'] ?? null) ? $f['max'] : null];
            $default = $f['default'] ?? null;
            if ($default !== null && ! self::validSetting($field, $default)) {
                throw new InvalidArgumentException("The default for setting \"{$f['key']}\" in {$path} doesn't fit its type.");
            }
            /** @var bool|int|string|null $default */
            $field['default'] = $default;
            $keys[] = $f['key'];
            $out[] = $field;
        }

        return $out;
    }

    /** Absolute path to the module's API routes file, if it has one. */
    public function routesFile(): ?string
    {
        $file = $this->path.'/routes/api.php';

        return is_file($file) ? $file : null;
    }

    /** Absolute path to the module's internal routes (cells, edge, control plane), if it has one. */
    public function internalRoutesFile(): ?string
    {
        $file = $this->path.'/routes/internal.php';

        return is_file($file) ? $file : null;
    }

    /** Absolute path to the module's live-update channel rules (routes/channels.php), if it has one. */
    public function channelsFile(): ?string
    {
        $file = $this->path.'/routes/channels.php';

        return is_file($file) ? $file : null;
    }

    /** Absolute path to the module's migrations directory, if it has one. */
    public function migrationsPath(): ?string
    {
        $dir = $this->path.'/Database/Migrations';

        return is_dir($dir) ? $dir : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private static function stringList(array $data, string $field, string $path): array
    {
        $value = $data[$field] ?? [];
        if (! is_array($value) || array_filter($value, static fn ($v): bool => ! is_string($v)) !== []) {
            throw new InvalidArgumentException("\"{$field}\" in {$path} must be a list of strings.");
        }

        /** @var list<string> */
        return array_values($value);
    }
}
