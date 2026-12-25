<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Console;

use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Routing\Router;

/**
 * Writes the catalogue of every module's actions, with the inputs each takes,
 * for the assistant (Sprint 47B, ADR-0136). Built from the module manifests
 * and the OpenAPI spec, so it can't drift from the real API; CI checks it.
 */
final class ExportActionsCommand extends Command
{
    protected $signature = 'buddy:actions {--source=../../packages/api-client/openapi.json} {--to=resources/openapi/buddy-actions.json}';

    protected $description = 'Export the actions the assistant can take, with their inputs';

    public function handle(ModuleRegistry $modules, Router $router): int
    {
        $spec = json_decode((string) file_get_contents(base_path((string) $this->option('source'))), true);
        if (! is_array($spec) || ! is_array($spec['paths'] ?? null)) {
            $this->error('Run scramble:export first.');

            return self::FAILURE;
        }
        $out = [];
        foreach ($modules->all() as $module) {
            foreach ($module->actions as $action) {
                $route = $router->getRoutes()->getByName($action['route']);
                if ($route === null) {
                    continue;
                }
                $method = strtolower(collect($route->methods())->reject(fn (string $m): bool => $m === 'HEAD')->first() ?? 'get');
                $path = '/'.preg_replace('#^api/v1/#', '', $route->uri());
                $op = $spec['paths'][$path][$method] ?? [];
                $out[] = ['key' => $action['key'], 'module' => $module->key, 'label' => $action['label'], 'permission' => $action['permission'],
                    'method' => strtoupper($method), 'path' => $path, 'params' => self::params(is_array($op) ? $op : [])];
            }
        }
        usort($out, fn (array $a, array $b): int => strcmp($a['key'], $b['key']));
        file_put_contents(base_path((string) $this->option('to')), json_encode(['actions' => $out], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->info(count($out).' actions written.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $op
     * @return array<string, array<string, mixed>>
     */
    private static function params(array $op): array
    {
        $params = [];
        foreach ((array) ($op['parameters'] ?? []) as $p) {
            if (is_array($p) && isset($p['name'], $p['in']) && in_array($p['in'], ['path', 'query'], true)) {
                $params[(string) $p['name']] = ['in' => $p['in'], 'required' => (bool) ($p['required'] ?? false)] + self::shape((array) ($p['schema'] ?? []));
            }
        }
        $content = (array) ($op['requestBody']['content'] ?? []);
        $schema = (array) (($content['application/json'] ?? $content['multipart/form-data'] ?? [])['schema'] ?? []);
        $required = (array) ($schema['required'] ?? []);
        foreach ((array) ($schema['properties'] ?? []) as $name => $prop) {
            $prop = (array) $prop;
            if (($prop['format'] ?? null) === 'binary') {
                continue; // files are attached in the app, not by the assistant
            }
            $params[(string) $name] = ['in' => 'body', 'required' => in_array($name, $required, true)] + self::shape($prop);
        }

        return $params;
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    private static function shape(array $s): array
    {
        $type = $s['type'] ?? 'string';
        $type = is_array($type) ? implode('|', array_values(array_filter($type, fn (mixed $t): bool => $t !== 'null'))) : (string) $type;

        return array_filter(['type' => $type, 'format' => $s['format'] ?? null, 'enum' => $s['enum'] ?? null, 'max' => $s['maxLength'] ?? $s['maximum'] ?? null,
            'about' => isset($s['description']) ? mb_substr((string) $s['description'], 0, 120) : null], fn (mixed $v): bool => $v !== null);
    }
}
