<?php

declare(strict_types=1);

namespace App\Support\Http;

use App\Support\Security\RequestSignature;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Signed calls from a cell to the control plane's internal API (ADR-0015).
 * The cell identifies itself with its cell id and the shared key.
 */
final class ControlPlaneClient
{
    /**
     * @param  array<string, mixed>  $body
     */
    public function put(string $path, array $body): Response
    {
        $key = config('uwh.control_plane.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('UWH_CONTROL_PLANE_KEY is not set.');
        }

        $path = '/internal/v1/'.ltrim($path, '/');
        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $headers = RequestSignature::headers((string) config('uwh.cell'), $key, 'PUT', $path, $json);

        return Http::withHeaders($headers)
            ->withBody($json, 'application/json')
            ->acceptJson()
            ->timeout(10)
            ->retry(2, 500, throw: false)
            ->put(rtrim((string) config('uwh.control_plane.url'), '/').$path)
            ->throw();
    }
}
