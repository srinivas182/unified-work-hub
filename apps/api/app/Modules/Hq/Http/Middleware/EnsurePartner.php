<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Middleware;

use App\Modules\Hq\Models\Partner;
use App\Modules\Hq\Models\PartnerUser;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Route middleware `partner`: someone at an active partner, signed in to the partner portal (Sprint 46A). */
final class EnsurePartner
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('partner')->user();
        if (! $user instanceof PartnerUser || Partner::query()->where('id', $user->partner_id)->where('status', 'active')->doesntExist()) {
            throw new AuthenticationException;
        }
        Auth::shouldUse('partner');

        return $next($request);
    }
}
