<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Services\Billing\Billing;
use App\Modules\Hq\Services\Billing\PaystackProvider;
use App\Modules\Hq\Services\Billing\ProviderEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Paystack confirms a subscription payment (signed with HMAC-SHA512), even if the customer closed the page (Sprint 29C). */
final readonly class PaystackWebhookController
{
    /** @unauthenticated */
    public function __invoke(Request $request, PaystackProvider $paystack, Billing $billing): JsonResponse
    {
        $event = $paystack->notification($request->getContent(), ['x-paystack-signature' => (string) $request->header('x-paystack-signature', '')]);
        if ($event === null) {
            return response()->json(['status' => 'refused'], 400); // wrong signature
        }
        $billing->fromProvider($event);

        // Events we don't act on still get 200, so the provider doesn't keep resending them.
        return response()->json(['status' => $event->kind === ProviderEvent::IGNORED ? 'ignored' : 'ok']);
    }
}
