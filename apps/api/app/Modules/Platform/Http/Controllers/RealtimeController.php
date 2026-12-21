<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * How the web app connects for live updates (Laravel Reverb, Pusher
 * protocol). The socket runs on the workspace's own address under /app, so
 * cookies, the edge and the firewall treat it like the rest of the API.
 * Only ids travel over the socket: screens reload what changed through the
 * API, with the usual permission checks.
 */
final readonly class RealtimeController
{
    /** @response array{enabled: bool, key: string|null, host: string, port: int, scheme: string} */
    public function __invoke(Request $request): JsonResponse
    {
        $enabled = config('broadcasting.default') === 'reverb' && (string) config('broadcasting.connections.reverb.key') !== '';
        $scheme = (string) config('uwh.web.scheme', 'https');
        $port = config('uwh.web.port');

        return response()->json([
            'enabled' => $enabled,
            'key' => $enabled ? (string) config('broadcasting.connections.reverb.key') : null,
            'host' => $request->getHost(),
            'port' => is_numeric($port) ? (int) $port : ($scheme === 'https' ? 443 : 80),
            'scheme' => $scheme,
        ]);
    }
}
