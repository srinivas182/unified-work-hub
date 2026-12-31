<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

use App\Modules\Hq\Services\PlatformSettings;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;

/**
 * Card payments for subscriptions through Stripe (Sprint 57F), as an alternative to Paystack.
 * The first payment happens on Stripe Checkout, which saves the card for later charges
 * (`setup_future_usage=off_session`); later charges use that customer and card with no one
 * present. Results are always read back from Stripe, never taken from the browser, and the
 * webhook is checked with Stripe's signature (HMAC-SHA256 over "timestamp.body").
 */
final readonly class StripeProvider implements PaymentProvider
{
    private const API = 'https://api.stripe.com/v1';

    /** Webhooks older than this are refused (Stripe's own default tolerance). */
    private const TOLERANCE_SECONDS = 300;

    public function __construct(private Http $http, private PlatformSettings $settings) {}

    public function supports(string $method): bool
    {
        return $method === 'card' && $this->secret() !== '';
    }

    public function checkout(string $method, string $reference, int $amountMinor, string $email, string $returnUrl): string
    {
        try {
            $r = $this->request()->asForm()->post(self::API.'/checkout/sessions', [
                'mode' => 'payment',
                'customer_creation' => 'always',
                'customer_email' => $email,
                'client_reference_id' => $reference,
                'success_url' => $returnUrl,
                'cancel_url' => $returnUrl,
                'payment_method_types' => ['card'],
                'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'zar', 'unit_amount' => $amountMinor, 'product_data' => ['name' => 'Unified Work Hub']]]],
                'payment_intent_data' => ['setup_future_usage' => 'off_session', 'metadata' => ['reference' => $reference]],
            ]);
        } catch (ConnectionException) {
            $r = null;
        }
        $url = $r?->json('url');
        if ($r === null || ! $r->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new ProblemException(502, 'payment-provider', 'Stripe didn’t start the payment', 'Stripe didn’t answer just now. Try again in a minute.');
        }

        return $url;
    }

    public function verify(string $method, string $reference): PaymentResult
    {
        $intent = $this->intentFor($reference);

        return $intent === null ? new PaymentResult(PaymentResult::PENDING, 0) : $this->result($intent);
    }

    public function charge(string $method, string $token, string $reference, int $amountMinor, string $email): PaymentResult
    {
        [$customer, $card] = array_pad(explode('|', $token, 2), 2, '');
        if ($customer === '' || $card === '') {
            return new PaymentResult(PaymentResult::FAILED, 0, failure: 'There’s no saved card. Pay once on the payment page to save one.');
        }
        try {
            $r = $this->request()->asForm()->post(self::API.'/payment_intents', [
                'amount' => $amountMinor, 'currency' => 'zar', 'customer' => $customer, 'payment_method' => $card,
                'off_session' => 'true', 'confirm' => 'true', 'receipt_email' => $email, 'metadata' => ['reference' => $reference],
            ]);
        } catch (ConnectionException) {
            return new PaymentResult(PaymentResult::FAILED, 0, failure: 'Stripe couldn’t be reached.');
        }
        // A declined card comes back as an error that still holds the payment intent.
        $intent = $r->json('error.payment_intent') ?? $r->json();

        return is_array($intent) ? $this->result($intent, $r->json('error.message')) : new PaymentResult(PaymentResult::FAILED, 0, failure: 'Stripe refused the charge.');
    }

    public function refund(string $reference): void
    {
        $intent = $this->intentFor($reference);
        if (is_string($intent['id'] ?? null)) {
            $this->request()->asForm()->post(self::API.'/refunds', ['payment_intent' => $intent['id']]);
        }
    }

    public function notification(string $rawBody, array $headers): ?string
    {
        $secret = $this->settings->value('stripe.webhook_secret');
        $header = $headers['stripe-signature'] ?? '';
        if ($secret === '' || $header === '') {
            return null;
        }
        $parts = [];
        foreach (explode(',', $header) as $piece) {
            [$k, $v] = array_pad(explode('=', trim($piece), 2), 2, '');
            $parts[$k][] = $v;
        }
        $time = (int) ($parts['t'][0] ?? 0);
        if ($time === 0 || abs(time() - $time) > self::TOLERANCE_SECONDS) {
            return null;
        }
        $expected = hash_hmac('sha256', $time.'.'.$rawBody, $secret);
        $ok = false;
        foreach ($parts['v1'] ?? [] as $candidate) {
            $ok = $ok || hash_equals($expected, $candidate);
        }
        if (! $ok) {
            return null;
        }
        $body = json_decode($rawBody, true);
        $object = is_array($body) && is_array($body['data']['object'] ?? null) ? $body['data']['object'] : [];
        $reference = match ($body['type'] ?? null) {
            'checkout.session.completed' => $object['client_reference_id'] ?? null,
            'payment_intent.succeeded' => $object['metadata']['reference'] ?? null,
            default => null,
        };

        return is_string($reference) && $reference !== '' ? $reference : null;
    }

    /** @return array<string, mixed>|null */
    private function intentFor(string $reference): ?array
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,100}$/', $reference) !== 1) {
            return null;
        }
        try {
            $r = $this->request()->get(self::API.'/payment_intents/search', ['query' => "metadata['reference']:'{$reference}'", 'limit' => 1]);
        } catch (ConnectionException) {
            return null;
        }
        $first = $r->json('data.0');

        return is_array($first) ? $first : null;
    }

    /** @param array<array-key, mixed> $intent */
    private function result(array $intent, mixed $error = null): PaymentResult
    {
        $status = match ($intent['status'] ?? '') {
            'succeeded' => PaymentResult::PAID,
            'canceled', 'requires_payment_method' => PaymentResult::FAILED,
            default => PaymentResult::PENDING,
        };
        if ($status === PaymentResult::PENDING && $error !== null) {
            $status = PaymentResult::FAILED;
        }
        $customer = is_string($intent['customer'] ?? null) ? $intent['customer'] : null;
        $card = is_string($intent['payment_method'] ?? null) ? $intent['payment_method'] : null;
        $token = $status === PaymentResult::PAID && $customer !== null && $card !== null ? $customer.'|'.$card : null;
        $failure = $status === PaymentResult::FAILED
            ? mb_substr(is_string($error) ? $error : (string) ($intent['last_payment_error']['message'] ?? 'The bank declined it.'), 0, 200)
            : null;

        return new PaymentResult($status, (int) ($intent['amount_received'] ?? $intent['amount'] ?? 0), isset($intent['id']) ? (string) $intent['id'] : null,
            $token, $token !== null ? $this->label($card) : null, $failure);
    }

    /** "Visa •••• 4242, expires 12/34", read from Stripe. */
    private function label(?string $card): ?string
    {
        if ($card === null) {
            return null;
        }
        try {
            $c = $this->request()->get(self::API.'/payment_methods/'.rawurlencode($card))->json('card');
        } catch (ConnectionException) {
            return 'Card';
        }

        return is_array($c) ? sprintf('%s •••• %s, expires %s/%s', ucfirst((string) ($c['brand'] ?? 'Card')), (string) ($c['last4'] ?? ''), (string) ($c['exp_month'] ?? ''), substr((string) ($c['exp_year'] ?? ''), -2)) : 'Card';
    }

    private function request(): PendingRequest
    {
        return $this->http->timeout(20)->withToken($this->secret())->acceptJson();
    }

    private function secret(): string
    {
        return $this->settings->value('stripe.secret_key');
    }
}
