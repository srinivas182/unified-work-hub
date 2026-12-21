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
    /** @param array<string, mixed> $body */
    public function put(Cell $cell, string $path, array $body): Response
    {
        $path = '/internal/v1/'.ltrim($path, '/');
        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $headers = RequestSignature::headers('control-plane', $cell->signing_key, 'PUT', $path, $json);

        try {
            return Http::withHeaders($headers)->acceptJson()->timeout(10)->retry(2, 500, throw: false)
                ->withBody($json, 'application/json')
                ->put(rtrim($cell->origin_url, '/').$path)->throw();
        } catch (ConnectionException|RequestException $e) {
            report($e);
            throw new ProblemException(503, 'cell-unavailable', 'Couldn’t reach the customer’s cell',
                "Cell {$cell->key} didn’t answer. Nothing was changed; try again shortly.");
        }
    }
}
