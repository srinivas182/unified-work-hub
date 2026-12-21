<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Services\WebUrl;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Route middleware `shared.host`: only on the shared address (`app.<platform domain>`). */
final class EnsureSharedHost
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (strtolower($request->getHost()) !== WebUrl::sharedHost()) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}
