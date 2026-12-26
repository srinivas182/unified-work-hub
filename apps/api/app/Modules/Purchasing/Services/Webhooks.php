<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Jobs\DeliverWebhook;
use App\Modules\Purchasing\Models\SupplierConnection;
use App\Modules\Purchasing\Models\WebhookDelivery;
use App\Support\Security\PublicHost;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Signed updates to suppliers' systems (Sprint 24D, ADR-0057), Stripe-style:
 * `Uwh-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "t.body">`, one v1 per
 * secret while an old secret is still valid, an event id for de-duplication.
 * Sent from a queue with retries; addresses are checked again before sending.
 */
final readonly class Webhooks
{
    public const EVENTS = ['order.sent', 'order.cancelled', 'order.received', 'order.message', 'invoice.confirmed', 'invoice.rejected', 'invoice.message'];

    /** After this many failed updates in a row the connection is paused and the company told. */
    public const PAUSE_AFTER = 20;

    /**
     * Queues an update for the supplier's active connection with this company, if there is one.
     *
     * @param  array<string, mixed>  $data
     */
    public function queue(string $companyId, ?string $supplierId, string $event, array $data): void
    {
        if ($supplierId === null) {
            return;
        }
        $connection = SupplierConnection::query()->where('company_id', $companyId)->where('supplier_id', $supplierId)
            ->where('status', SupplierConnection::ACTIVE)->whereNotNull('webhook_url')->first();
        if (! $connection instanceof SupplierConnection) {
            return;
        }
        $delivery = WebhookDelivery::query()->create(['company_id' => $companyId, 'connection_id' => $connection->id, 'event' => $event,
            'payload' => ['id' => null, 'type' => $event, 'created' => Carbon::now()->getTimestamp(), 'data' => $data]]);
        $delivery->forceFill(['payload' => ['id' => $delivery->id] + $delivery->payload])->save();
        DeliverWebhook::dispatch($delivery->group_id, $delivery->id)->afterCommit();
    }

    /**
     * The signature header for a body at a time, with every secret still valid.
     */
    public static function signature(string $body, int $time, string $secret, ?string $oldSecret = null): string
    {
        $parts = ["t={$time}", 'v1='.hash_hmac('sha256', "{$time}.{$body}", $secret)];
        if ($oldSecret !== null) {
            $parts[] = 'v1='.hash_hmac('sha256', "{$time}.{$body}", $oldSecret);
        }

        return implode(',', $parts);
    }

    /** Sends one update now; returns whether it was delivered. Call inside the workspace's context. */
    public function send(WebhookDelivery $delivery): bool
    {
        $connection = SupplierConnection::query()->find($delivery->connection_id);
        if (! $connection instanceof SupplierConnection || $connection->status !== SupplierConnection::ACTIVE || $connection->webhook_url === null || $connection->secret_enc === null) {
            $delivery->forceFill(['status' => 'failed', 'last_error' => 'The connection isn’t active.'])->save();

            return true; // nothing more to try
        }
        $problem = self::urlProblem($connection->webhook_url);
        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $old = $connection->old_secret_enc !== null && $connection->old_secret_until?->isFuture() ? Crypt::decryptString($connection->old_secret_enc) : null;
        $code = null;
        $error = $problem;
        if ($problem === null) {
            try {
                $response = Http::withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'UnifiedWorkHub-Webhooks/1',
                    'Uwh-Event-Id' => $delivery->id,
                    'Uwh-Event-Type' => $delivery->event,
                    'Uwh-Signature' => self::signature($body, Carbon::now()->getTimestamp(), Crypt::decryptString($connection->secret_enc), $old),
                ])->withOptions(['allow_redirects' => false, ...(PublicHost::pinned($connection->webhook_url, [443, 8443]) ?? throw new \RuntimeException('Address refused.'))])->timeout(10)->withBody($body, 'application/json')->post($connection->webhook_url);
                $code = $response->status();
                $error = $response->successful() ? null : "Their system answered {$code}.";
            } catch (\Throwable) {
                $error = 'We couldn’t reach their system.';
            }
        }
        $delivery->forceFill(['attempts' => $delivery->attempts + 1, 'last_code' => $code, 'last_error' => $error,
            'status' => $error === null ? 'delivered' : 'pending', 'delivered_at' => $error === null ? Carbon::now() : null])->save();
        $connection->forceFill(['failures' => $error === null ? 0 : $connection->failures + 1])->save();
        if ($error !== null && $connection->failures >= self::PAUSE_AFTER) {
            $connection->forceFill(['status' => SupplierConnection::PAUSED, 'paused_reason' => 'Paused after '.self::PAUSE_AFTER.' updates in a row didn’t reach their system.'])->save();
        }

        return $error === null;
    }

    /** A plain-language problem with a webhook address, or null when it's fine. */
    public static function urlProblem(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return 'Use an https address, like https://erp.yourcompany.co.za/uwh-updates.';
        }

        return PublicHost::problem($parts['host'], (int) ($parts['port'] ?? 443), [443, 8443]);
    }
}
