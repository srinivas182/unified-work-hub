<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Http\Controllers;

use App\Modules\Inbox\Services\WhatsAppInbound;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * WhatsApp webhooks for this workspace (Meta sends them to the workspace's
 * own address, set when a number is connected). Every POST must carry
 * Meta's signature over the raw body, made with our app secret.
 *
 * @unauthenticated
 */
final readonly class WhatsAppWebhookController
{
    /** Meta's one-off check that this address is ours. */
    public function verify(Request $request): Response
    {
        $expected = (string) config('uwh.inbox.whatsapp.verify_token');
        $given = (string) $request->query('hub_verify_token', '');
        if ($request->query('hub_mode') !== 'subscribe' || $expected === '' || ! hash_equals($expected, $given)) {
            return response('Forbidden', 403);
        }

        return response((string) $request->query('hub_challenge', ''), 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, WhatsAppInbound $inbound, TenantContextManager $tenancy, Organisations $organisations): JsonResponse
    {
        $secret = (string) config('uwh.inbox.whatsapp.app_secret');
        $raw = (string) $request->getContent();
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        if ($secret === '' || ! hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $signature)) {
            return response()->json(['type' => 'about:blank', 'title' => 'Invalid signature', 'status' => 401], 401);
        }
        $payload = json_decode($raw, true);
        if (! is_array($payload) || ($payload['object'] ?? '') !== 'whatsapp_business_account') {
            return response()->json(['status' => 'ignored']);
        }

        // The number may belong to any company in the group.
        $groupId = (string) $request->attributes->get('uwh.group_id');
        $tenancy->run(new TenantContext($groupId, $organisations->companyIds()), fn () => $inbound->handle($payload));

        return response()->json(['status' => 'ok']);
    }
}
