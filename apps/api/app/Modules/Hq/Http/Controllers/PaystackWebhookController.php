<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Services\Billing\Billing;
use App\Modules\Hq\Services\Billing\PaystackProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Paystack confirms a subscription payment (signed with HMAC-SHA512), even if the customer closed the page (Sprint 29C). */
final readonly class PaystackWebhookController
{
    /** @unauthenticated */
    public function __invoke(Request $request, PaystackProvider $paystack, Billing $billing): JsonResponse
    {
        $reference = $paystack->notification($request->getContent(), ['x-paystack-signature' => (string) $request->header('x-paystack-signature', '')]);
        if ($reference === null) {
            return response()->json(['status' => 'ignored'], 400);
        }
        $billing->confirmFromProvider($reference);

        return response()->json(['status' => 'ok']);
    }
}
