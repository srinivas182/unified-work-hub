<?php

declare(strict_types=1);

namespace App\Support\Security;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Accepts a request only if it is signed by a known party, is fresh, and has
 * not been seen before. Applied to every `/internal/v1` route.
 */
final readonly class VerifyInternalRequest
{
    public const EDGE_KEY_ID = 'edge';

    public function __construct(private SigningKeys $keys, private Cache $cache) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $keyId = (string) $request->header(RequestSignature::HEADER_KEY_ID, '');
        $timestamp = (string) $request->header(RequestSignature::HEADER_TIMESTAMP, '');
        $nonce = (string) $request->header(RequestSignature::HEADER_NONCE, '');
        $signature = (string) $request->header(RequestSignature::HEADER_SIGNATURE, '');

        $key = $keyId !== '' ? $this->keys->keyFor($keyId) : null;

        if ($key === null || ctype_digit($timestamp) === false || strlen($nonce) < 16 || $signature === '') {
            $this->refused('unsigned', $request, $keyId);
            throw new HttpException(401, 'Unsigned internal request.');
        }

        if (abs(time() - (int) $timestamp) > RequestSignature::MAX_AGE_SECONDS) {
            $this->refused('expired', $request, $keyId);
            throw new HttpException(401, 'Expired internal request.');
        }

        $expected = RequestSignature::compute(
            $request->method(),
            $request->getRequestUri(),
            (string) $request->getContent(),
            (int) $timestamp,
            $nonce,
            $key,
        );

        if (! hash_equals($expected, $signature)) {
            $this->refused('bad-signature', $request, $keyId);
            throw new HttpException(401, 'Invalid internal request signature.');
        }

        // Single use: a captured request can't be replayed inside the time window.
        if (! $this->cache->add('internal-nonce:'.$keyId.':'.$nonce, true, RequestSignature::MAX_AGE_SECONDS * 2)) {
            $this->refused('replayed', $request, $keyId);
            throw new HttpException(401, 'Replayed internal request.');
        }

        // The edge may call only routes that opt in with ->defaults('edge', true)
        // (e.g. inbound email), never the control plane's routes.
        if ($keyId === self::EDGE_KEY_ID && ($request->route()?->defaults['edge'] ?? false) !== true) {
            throw new HttpException(403, 'The edge may not call this route.');
        }

        $request->attributes->set('uwh.key_id', $keyId);

        return $next($request);
    }

    /** One line per refused call, so a wrong key between the edge and a cell shows in the logs (no secrets, no bodies). */
    private function refused(string $why, Request $request, string $keyId): void
    {
        Log::warning('internal-request.refused', ['why' => $why, 'key_id' => $keyId !== '' ? mb_substr($keyId, 0, 40) : null, 'path' => $request->path()]);
    }
}
