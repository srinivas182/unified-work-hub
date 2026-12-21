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
        return $this->send('PUT', $path, $body);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function post(string $path, array $body): Response
    {
        return $this->send('POST', $path, $body);
    }

    public function get(string $path): Response
    {
        return $this->send('GET', $path, null);
    }

    public function delete(string $path): Response
    {
        return $this->send('DELETE', $path, null);
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function send(string $method, string $path, ?array $body): Response
    {
        $key = config('uwh.control_plane.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('UWH_CONTROL_PLANE_KEY is not set.');
        }

        $path = '/internal/v1/'.ltrim($path, '/');
        $json = $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $headers = RequestSignature::headers((string) config('uwh.cell'), $key, $method, $path, $json);

        $request = Http::withHeaders($headers)->acceptJson()->timeout(10)->retry(2, 500, throw: false);
        if ($body !== null) {
            $request = $request->withBody($json, 'application/json');
        }

        return $request->send($method, rtrim((string) config('uwh.control_plane.url'), '/').$path)->throw();
    }
}
