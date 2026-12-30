<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services\Gateways;

use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;
use App\Modules\Integrations\Models\Connection;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\Factory as Http;

/**
 * Yoco Checkout (Sprint 56B): a checkout for the exact amount; the result arrives only by
 * webhook, signed with Standard Webhooks (HMAC-SHA256 over "id.timestamp.body" with the
 * base64 key after whsec_). The webhook is registered with Yoco the first time a
 * company takes a payment, and its secret kept with the company's keys.
 */
final readonly class Yoco implements Gateway
{
    private const API = 'https://payments.yoco.com/api';

    public function __construct(private Http $http) {}

    /** @return list<string> */
    public function currencies(): array
    {
        return ['ZAR'];
    }

    public function start(array $c, PaymentRequest $request): PaymentStart
    {
        $this->ensureWebhook($c, $request->accountNotifyUrl ?? $request->notifyUrl);
        $response = $this->http->timeout(15)->withToken($c['credentials']['secret_key'])->acceptJson()
            ->withHeaders(['Idempotency-Key' => $request->reference])
            ->post(self::API.'/checkouts', [
                'amount' => $request->amountMinor,
                'currency' => 'ZAR',
                'successUrl' => $request->returnUrl,
                'cancelUrl' => $request->cancelUrl,
                'failureUrl' => $request->cancelUrl,
                'externalId' => $request->reference,
                'metadata' => ['reference' => $request->reference, 'description' => mb_substr($request->description, 0, 100)],
            ]);
        $url = $response->json('redirectUrl');
        $id = $response->json('id');
        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://') || ! is_string($id)) {
            throw new ProblemException(502, 'payment-provider', 'Yoco didn’t start the payment', 'Yoco didn’t accept the payment just now. Try again, or pay by EFT.');
        }

        return new PaymentStart($url, $id);
    }

    public function verify(array $c, string $reference, ?string $providerReference): PaymentResult
    {
        return new PaymentResult($reference, PaymentResult::PENDING, 0); // Yoco confirms by webhook only
    }

    public function notification(array $c, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        if (! self::signed($rawBody, $headers, (string) ($c['credentials']['webhook_secret'] ?? ''))) {
            return null;
        }
        $event = json_decode($rawBody, true);
        $payload = is_array($event) && is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $meta = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
        $reference = (string) ($meta['reference'] ?? '');
        if ($reference === '') {
            return null;
        }
        $status = match ($event['type'] ?? '') {
            'payment.succeeded' => ($payload['status'] ?? 'succeeded') === 'succeeded' ? PaymentResult::PAID : PaymentResult::PENDING,
            'payment.failed' => PaymentResult::FAILED,
            default => PaymentResult::PENDING,
        };

        return new PaymentResult($reference, $status, (int) ($payload['amount'] ?? 0), isset($payload['id']) ? (string) $payload['id'] : null);
    }

    public function lookup(array $fields, string $rawBody): array
    {
        $event = json_decode($rawBody, true);
        $meta = is_array($event) && is_array($event['payload']['metadata'] ?? null) ? $event['payload']['metadata'] : [];

        return array_filter(['reference' => (string) ($meta['reference'] ?? ''), 'provider_reference' => (string) ($meta['checkoutId'] ?? '')]);
    }

    /**
     * Standard Webhooks check, rejecting anything older than three minutes.
     *
     * @param  array<string, string>  $headers
     */
    public static function signed(string $body, array $headers, string $secret, ?int $now = null): bool
    {
        $id = $headers['webhook-id'] ?? '';
        $timestamp = (int) ($headers['webhook-timestamp'] ?? 0);
        if ($secret === '' || $id === '' || $timestamp === 0 || abs(($now ?? time()) - $timestamp) > 180) {
            return false;
        }
        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);
        if ($key === false) {
            return false;
        }
        $expected = base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$body, $key, true));
        foreach (explode(' ', $headers['webhook-signature'] ?? '') as $entry) {
            [$version, $sig] = array_pad(explode(',', $entry, 2), 2, '');
            if ($version === 'v1' && hash_equals($expected, $sig)) {
                return true;
            }
        }

        return false;
    }

    /** @param array{id: string, credentials: array<string, string>} $c */
    private function ensureWebhook(array $c, string $url): void
    {
        if (($c['credentials']['webhook_secret'] ?? '') !== '') {
            return;
        }
        $response = $this->http->timeout(15)->withToken($c['credentials']['secret_key'])->acceptJson()
            ->post(self::API.'/webhooks', ['name' => 'unified-work-hub-'.substr($c['id'], -8), 'url' => $url]);
        $secret = $response->json('secret');
        if (! $response->successful() || ! is_string($secret) || ! str_starts_with($secret, 'whsec_')) {
            throw new ProblemException(502, 'payment-provider', 'Yoco isn’t ready', 'We couldn’t set up payment confirmations with Yoco. Try again shortly.');
        }
        $connection = Connection::query()->findOrFail($c['id']);
        $connection->forceFill(['credentials' => $connection->credentials + ['webhook_secret' => $secret]])->save();
    }
}
