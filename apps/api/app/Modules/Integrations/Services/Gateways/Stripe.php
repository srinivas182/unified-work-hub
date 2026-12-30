<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services\Gateways;

use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\Factory as Http;

/**
 * Stripe Checkout (Sprint 56B): a Checkout Session for the exact amount; checked by
 * fetching the session when the payer comes back; an optional webhook signed with
 * the endpoint's secret (Stripe-Signature: t=…,v1=HMAC-SHA256 of "t.body").
 */
final readonly class Stripe implements Gateway
{
    /** Stripe currencies that have no minor unit (amounts are whole units). */
    private const ZERO_DECIMAL = ['JPY', 'KRW', 'VND', 'XAF', 'XOF', 'UGX', 'RWF', 'CLP', 'PYG', 'BIF', 'DJF', 'GNF', 'KMF', 'MGA', 'VUV', 'XPF'];

    public function __construct(private Http $http) {}

    public function currencies(): ?array
    {
        return null;
    }

    public function start(array $c, PaymentRequest $request): PaymentStart
    {
        if (in_array(strtoupper($request->currency), self::ZERO_DECIMAL, true)) {
            throw new ProblemException(422, 'currency', 'Not available in this currency', 'Pay by EFT, or ask for an invoice in another currency.');
        }
        $params = [
            'mode' => 'payment',
            'client_reference_id' => $request->reference,
            'success_url' => $request->returnUrl,
            'cancel_url' => $request->cancelUrl,
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => strtolower($request->currency),
            'line_items[0][price_data][unit_amount]' => $request->amountMinor,
            'line_items[0][price_data][product_data][name]' => mb_substr($request->description, 0, 250),
            'metadata[reference]' => $request->reference,
            'payment_intent_data[metadata][reference]' => $request->reference,
        ];
        if ($request->email !== null) {
            $params['customer_email'] = $request->email;
        }
        $response = $this->http->timeout(15)->withToken($c['credentials']['secret_key'])->asForm()
            ->withHeaders(['Idempotency-Key' => $request->reference])
            ->post('https://api.stripe.com/v1/checkout/sessions', $params);
        $url = $response->json('url');
        $id = $response->json('id');
        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://') || ! is_string($id)) {
            throw new ProblemException(502, 'payment-provider', 'Stripe didn’t start the payment', 'Stripe didn’t accept the payment just now. Try again, or pay by EFT.');
        }

        return new PaymentStart($url, $id);
    }

    public function verify(array $c, string $reference, ?string $providerReference): PaymentResult
    {
        if ($providerReference === null || ! str_starts_with($providerReference, 'cs_')) {
            return new PaymentResult($reference, PaymentResult::PENDING, 0);
        }
        $response = $this->http->timeout(15)->withToken($c['credentials']['secret_key'])
            ->get('https://api.stripe.com/v1/checkout/sessions/'.rawurlencode($providerReference));

        return $response->successful() ? self::result($reference, (array) $response->json()) : new PaymentResult($reference, PaymentResult::PENDING, 0);
    }

    public function notification(array $c, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        $secret = $c['credentials']['webhook_secret'] ?? '';
        if ($secret === '' || ! self::signed($rawBody, (string) ($headers['stripe-signature'] ?? ''), $secret)) {
            return null;
        }
        $event = json_decode($rawBody, true);
        if (! is_array($event) || ! in_array($event['type'] ?? '', ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'checkout.session.expired'], true)) {
            return null;
        }
        $session = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
        $reference = (string) ($session['client_reference_id'] ?? '');

        return $reference === '' ? null : self::result($reference, $session, ($event['type'] ?? '') === 'checkout.session.async_payment_failed');
    }

    public function lookup(array $fields, string $rawBody): array
    {
        $event = json_decode($rawBody, true);
        $session = is_array($event) && is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];

        return array_filter(['reference' => (string) ($session['client_reference_id'] ?? ''), 'provider_reference' => (string) ($session['id'] ?? '')]);
    }

    /** Stripe-Signature check, rejecting anything older than five minutes. */
    public static function signed(string $body, string $header, string $secret, ?int $now = null): bool
    {
        $parts = [];
        foreach (explode(',', $header) as $piece) {
            [$k, $v] = array_pad(explode('=', trim($piece), 2), 2, '');
            $parts[$k][] = $v;
        }
        $t = (int) ($parts['t'][0] ?? 0);
        if ($t === 0 || abs(($now ?? time()) - $t) > 300) {
            return false;
        }
        $expected = hash_hmac('sha256', $t.'.'.$body, $secret);
        foreach ($parts['v1'] ?? [] as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<array-key, mixed> $session */
    private static function result(string $reference, array $session, bool $failed = false): PaymentResult
    {
        $status = match (true) {
            $failed, ($session['status'] ?? '') === 'expired' => PaymentResult::FAILED,
            ($session['payment_status'] ?? '') === 'paid' => PaymentResult::PAID,
            default => PaymentResult::PENDING,
        };
        $intent = $session['payment_intent'] ?? null;

        return new PaymentResult($reference, $status, (int) ($session['amount_total'] ?? 0), is_string($intent) ? $intent : (isset($session['id']) ? (string) $session['id'] : null));
    }
}
