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
                $params = self::params(is_array($op) ? $op : [], (array) ($spec['components']['schemas'] ?? []));
                if (in_array($method, ['patch', 'put'], true)) {
                    // A change sends only what changes; shared schemas can't say that, so nothing in the body is required.
                    unset($params['company_id']);
                    $params = array_map(fn (array $p): array => ($p['in'] ?? '') === 'body' ? ['required' => false] + $p : $p, $params);
                }
                $out[] = ['key' => $action['key'], 'module' => $module->key, 'label' => $action['label'], 'permission' => $action['permission'],
                    'method' => strtoupper($method), 'path' => $path, 'params' => (object) $params];
            }
        }
        usort($out, fn (array $a, array $b): int => strcmp($a['key'], $b['key']));
        file_put_contents(base_path((string) $this->option('to')), json_encode(['actions' => $out], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->info(count($out).' actions written.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $op
     * @param  array<string, mixed>  $schemas  the spec's shared schemas, for "$ref"
     * @return array<string, array<string, mixed>>
     */
    private static function params(array $op, array $schemas): array
    {
        $params = [];
        foreach ((array) ($op['parameters'] ?? []) as $p) {
            if (is_array($p) && isset($p['name'], $p['in']) && in_array($p['in'], ['path', 'query'], true)) {
                $params[(string) $p['name']] = ['in' => $p['in'], 'required' => (bool) ($p['required'] ?? false)] + self::shape((array) ($p['schema'] ?? []), $schemas);
            }
        }
        $content = (array) ($op['requestBody']['content'] ?? []);
        $schema = self::resolve((array) (($content['application/json'] ?? $content['multipart/form-data'] ?? [])['schema'] ?? []), $schemas);
        $required = (array) ($schema['required'] ?? []);
        foreach ((array) ($schema['properties'] ?? []) as $name => $prop) {
            $prop = self::resolve((array) $prop, $schemas);
            if (($prop['format'] ?? null) === 'binary') {
                continue; // files are attached in the app, not by the assistant
            }
            $params[(string) $name] = ['in' => 'body', 'required' => in_array($name, $required, true)] + self::shape($prop, $schemas);
        }

        return $params;
    }

    /**
     * Follows a "$ref" to a shared schema.
     *
     * @param  array<string, mixed>  $s
     * @param  array<string, mixed>  $schemas
     * @return array<string, mixed>
     */
    private static function resolve(array $s, array $schemas): array
    {
        $ref = $s['$ref'] ?? null;
        if (is_string($ref) && str_starts_with($ref, '#/components/schemas/')) {
            $target = $schemas[substr($ref, strlen('#/components/schemas/'))] ?? null;

            return is_array($target) ? $target : [];
        }
        if (is_array($s['allOf'] ?? null)) {
            // A form request plus extra fields checked in the controller: one object with all of them.
            $merged = ['type' => 'object', 'properties' => [], 'required' => []];
            foreach ($s['allOf'] as $part) {
                $part = self::resolve(is_array($part) ? $part : [], $schemas);
                $merged['properties'] += (array) ($part['properties'] ?? []);
                $merged['required'] = [...$merged['required'], ...(array) ($part['required'] ?? [])];
            }

            return $merged;
        }

        return $s;
    }

    /**
     * @param  array<string, mixed>  $s
     * @param  array<string, mixed>  $schemas  the spec's shared schemas, for "$ref"
     * @return array<string, mixed>
     */
    private static function shape(array $s, array $schemas = []): array
    {
        $type = $s['type'] ?? 'string';
        $type = is_array($type) ? implode('|', array_values(array_filter($type, fn (mixed $t): bool => $t !== 'null'))) : (string) $type;

        // A list: what each item holds ("description*:string, quantity_milli*:integer"), so the assistant can fill it in.
        $items = null;
        if ($type === 'array' && is_array($s['items'] ?? null)) {
            $item = self::resolve($s['items'], $schemas);
            if (is_array($item['properties'] ?? null)) {
                $need = (array) ($item['required'] ?? []);
                $items = implode(', ', array_map(fn (string $n, mixed $p): string => $n.(in_array($n, $need, true) ? '*' : '').':'.(is_array($p) ? (is_string($p['type'] ?? null) ? $p['type'] : 'string') : 'string'),
                    array_keys($item['properties']), $item['properties']));
            } elseif (is_string($item['type'] ?? null)) {
                $items = $item['type'].(isset($item['format']) ? '['.$item['format'].']' : '');
            }
        }

        return array_filter(['type' => $type, 'format' => $s['format'] ?? null, 'enum' => $s['enum'] ?? null, 'max' => $s['maxLength'] ?? $s['maximum'] ?? null,
            'items' => $items, 'about' => isset($s['description']) ? mb_substr((string) $s['description'], 0, 120) : null], fn (mixed $v): bool => $v !== null);
    }
}
