<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Services\Billing\Billing;
use App\Modules\Hq\Services\Billing\StripeProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Stripe confirms a subscription payment (Stripe-Signature, HMAC-SHA256), even if the customer closed the page (Sprint 57F). */
final readonly class StripeWebhookController
{
    /** @unauthenticated */
    public function __invoke(Request $request, StripeProvider $stripe, Billing $billing): JsonResponse
    {
        $reference = $stripe->notification($request->getContent(), ['stripe-signature' => (string) $request->header('stripe-signature', '')]);
        if ($reference === null) {
            return response()->json(['status' => 'ignored'], 400);
        }
        $billing->confirmFromProvider($reference);

        return response()->json(['status' => 'ok']);
    }
}
