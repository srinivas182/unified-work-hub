<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Models\Cell;
use App\Support\Http\ProblemException;
use App\Support\Security\RequestSignature;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Signed calls from the control plane to a cell's internal API (ADR-0015).
 * Signed with the cell's own key under the key id "control-plane".
 */
final class CellClient
{
    /**
     * A signed POST for long work, like moving a workspace (Sprint 47A-2): no retries, a longer wait.
     *
     * @param  array<string, mixed>  $body
     */
    public function post(Cell $cell, string $path, array $body, int $timeout = 300): Response
    {
        $path = '/internal/v1/'.ltrim($path, '/');
        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $headers = RequestSignature::headers('control-plane', $cell->signing_key, 'POST', $path, $json);

        try {
            return Http::withHeaders($headers)->acceptJson()->timeout($timeout)->withBody($json, 'application/json')->post(rtrim($cell->origin_url, '/').$path)->throw();
        } catch (ConnectionException $e) {
            throw new ProblemException(503, 'cell-unavailable', 'Couldn’t reach the cell', "Cell {$cell->key} didn’t answer.");
        } catch (RequestException $e) {
            $detail = $e->response->json('detail');
            throw new ProblemException($e->response->status() >= 500 ? 503 : 409, 'cell-refused', 'The cell said no', is_string($detail) ? $detail : "Cell {$cell->key} refused ({$e->response->status()}).");
        }
    }

    /** @param array<string, mixed> $body */
    public function put(Cell $cell, string $path, array $body): Response
    {
        $path = '/internal/v1/'.ltrim($path, '/');
        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $headers = RequestSignature::headers('control-plane', $cell->signing_key, 'PUT', $path, $json);

        try {
            return Http::withHeaders($headers)->acceptJson()->timeout(10)->retry(2, 500, fn (\Throwable $e): bool => $e instanceof ConnectionException, throw: false)
                ->withBody($json, 'application/json')
                ->put(rtrim($cell->origin_url, '/').$path)->throw();
        } catch (ConnectionException|RequestException $e) {
            report($e);
            throw new ProblemException(503, 'cell-unavailable', 'Couldn’t reach the customer’s cell',
                "Cell {$cell->key} didn’t answer. Nothing was changed; try again shortly.");
        }
    }
}
