<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\PartnerUser;
use App\Modules\Hq\Services\Partners\PartnerPortal;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/** The partner portal (Sprint 46A, ADR-0131). */
final readonly class PartnerPortalController
{
    public function __construct(private PartnerPortal $portal) {}

    /** @unauthenticated */
    public function link(Request $request): JsonResponse
    {
        $d = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $this->portal->sendLink((string) $d['email'], (string) $request->ip());

        return response()->json(['status' => 'check_email'], 202);
    }

    /** @unauthenticated */
    public function signIn(Request $request): JsonResponse
    {
        $d = $request->validate(['token' => ['required', 'string', 'max:64']]);
        $user = $this->portal->signIn($request, (string) $d['token']);

        return response()->json(['data' => $this->portal->overview($user)]);
    }

    public function overview(): JsonResponse
    {
        return response()->json(['data' => $this->portal->overview(self::user())]);
    }

    public function invite(Request $request): JsonResponse
    {
        $d = $request->validate(['customer_name' => ['required', 'string', 'min:2', 'max:160'], 'email' => ['required', 'email', 'max:254'], 'note' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => $this->portal->invite(self::user(), (string) $d['customer_name'], (string) $d['email'], isset($d['note']) ? (string) $d['note'] : null)], 201);
    }

    public function signOut(Request $request): Response
    {
        Auth::guard('partner')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    private static function user(): PartnerUser
    {
        $user = Auth::guard('partner')->user();

        return $user instanceof PartnerUser ? $user : throw new AuthenticationException;
    }
}
