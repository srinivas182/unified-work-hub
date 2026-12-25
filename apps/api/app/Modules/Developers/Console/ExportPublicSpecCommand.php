<?php

declare(strict_types=1);

namespace App\Modules\Developers\Console;

use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;

/**
 * Writes the partner-facing OpenAPI file (Sprint 45B, ADR-0128): only the
 * operations API keys can reach, with the scope each needs, from the full
 * document `scramble:export` writes. Run by `composer run openapi`, so CI
 * catches it when out of date, like the full document.
 */
final class ExportPublicSpecCommand extends Command
{
    protected $signature = 'developers:public-spec {--source=../../packages/api-client/openapi.json} {--to=resources/openapi/public-api.json}';

    protected $description = 'Write the public API OpenAPI file from the full one';

    public function handle(ModuleRegistry $modules): int
    {
        $source = base_path((string) $this->option('source'));
        $full = json_decode((string) file_get_contents($source), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($full) || ! is_array($full['paths'] ?? null)) {
            $this->error('That file isn’t an OpenAPI document.');

            return self::FAILURE;
        }
        $routes = $modules->publicRoutes();
        $scopes = $modules->publicApi();
        $paths = [];
        foreach ($full['paths'] as $path => $operations) {
            foreach ((array) $operations as $method => $operation) {
                $id = is_array($operation) && is_string($operation['operationId'] ?? null) ? 'api.'.$operation['operationId'] : null;
                if ($id === null || ! isset($routes[$id])) {
                    continue;
                }
                $scope = $routes[$id];
                $operation['security'] = [['apiKey' => [$scope]]];
                $operation['description'] = trim(($operation['description'] ?? '')."\n\nNeeds the `{$scope}` scope ({$scopes[$scope]['label']}).");
                $paths[$path][$method] = $operation;
            }
        }
        ksort($paths);
        $spec = [
            'openapi' => $full['openapi'] ?? '3.1.0',
            'info' => ['title' => 'Unified Work Hub public API', 'version' => '1',
                'description' => 'Use an API key from Settings → Developers as a Bearer token. Each key works for one company, with the scopes chosen when it was made, and with the permissions of the person who made it. 300 requests a minute per key. Errors are RFC 9457 problem details.'],
            'servers' => [['url' => 'https://{workspace}/api/v1', 'variables' => ['workspace' => ['default' => 'yourcompany.unifiedworkhub.co.za']]]],
            'paths' => $paths,
            'components' => ['securitySchemes' => ['apiKey' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'An API key starting uwh_live_']],
                'schemas' => $this->usedSchemas($paths, (array) ($full['components']['schemas'] ?? []))],
        ];
        $to = base_path((string) $this->option('to'));
        file_put_contents($to, json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->info(count($paths).' paths written to '.$this->option('to'));

        return self::SUCCESS;
    }

    /**
     * Only the schemas the kept operations refer to, followed through.
     *
     * @param  array<string, mixed>  $paths
     * @param  array<mixed>  $all
     * @return array<string, mixed>
     */
    private function usedSchemas(array $paths, array $all): array
    {
        $used = [];
        $queue = [$paths];
        while ($queue !== []) {
            $json = (string) json_encode(array_pop($queue));
            preg_match_all('#"\#\\\\/components\\\\/schemas\\\\/([^"]+)"#', $json, $m);
            foreach ($m[1] as $name) {
                if (! isset($used[$name]) && isset($all[$name])) {
                    $used[$name] = $all[$name];
                    $queue[] = $all[$name];
                }
            }
        }
        ksort($used);

        return $used;
    }
}
