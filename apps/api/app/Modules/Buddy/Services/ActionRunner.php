<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Services;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

/**
 * Runs an action as the person, through the real API (Sprint 47B, ADR-0136):
 * the same route, validation, permissions, tenant checks and audit as if
 * they had pressed the button themselves. Nothing is bypassed.
 */
final readonly class ActionRunner
{
    public function __construct(private Kernel $kernel) {}

    /**
     * @param  array{method: string, path: string, params: array<string, array<string, mixed>>}  $action
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, status: int, data: mixed, message: string}
     */
    public function run(Request $original, array $action, array $input): array
    {
        $path = $action['path'];
        $query = [];
        $body = [];
        foreach ($action['params'] as $name => $p) {
            if (! array_key_exists($name, $input)) {
                continue;
            }
            $value = $input[$name];
            match ($p['in'] ?? 'body') {
                'path' => $path = str_replace('{'.$name.'}', rawurlencode(is_scalar($value) ? (string) $value : ''), $path),
                'query' => $query[$name] = $value,
                default => $body[$name] = $value,
            };
        }
        if (preg_match('/\{[a-z_]+\}/', $path) === 1) {
            return ['ok' => false, 'status' => 422, 'data' => null, 'message' => 'Something it needed to know was missing.'];
        }
        $url = $original->getSchemeAndHttpHost().'/api/v1'.$path.($query === [] ? '' : '?'.http_build_query($query));
        $sub = Request::create($url, $action['method'], [], $original->cookies->all(), [], $original->server->all(), $action['method'] === 'GET' ? null : (string) json_encode($body));
        foreach (['Authorization', 'Cookie', 'Origin', 'Referer', 'X-XSRF-TOKEN', 'X-UWH-Tenant', 'User-Agent'] as $h) {
            if ($original->headers->has($h)) {
                $sub->headers->set($h, (string) $original->headers->get($h));
            }
        }
        $sub->headers->set('Accept', 'application/json');
        $sub->headers->set('Content-Type', 'application/json');
        $sub->headers->set('X-UWH-Buddy', '1');

        try {
            $response = $this->kernel->handle($sub);
        } finally {
            app()->instance('request', $original); // the person's own request carries on
        }
        $json = json_decode((string) $response->getContent(), true);
        $status = $response->getStatusCode();
        $message = is_array($json) ? (string) ($json['detail'] ?? $json['message'] ?? '') : '';

        return ['ok' => $status < 400, 'status' => $status, 'data' => is_array($json) ? ($json['data'] ?? $json) : null, 'message' => $message];
    }
}
