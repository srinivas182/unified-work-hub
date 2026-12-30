<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services\Gateways;

use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\Factory as Http;

/** Paystack (Sprint 22D): verify on return; webhook signed with HMAC-SHA512 of the body with the secret key. */
final readonly class Paystack implements Gateway
{
    public function __construct(private Http $http) {}

    /** @return list<string> */
    public function currencies(): array
    {
        return ['ZAR', 'NGN', 'GHS', 'KES', 'USD'];
    }

    public function start(array $c, PaymentRequest $request): PaymentStart
    {
        if ($request->email === null) {
            throw new ProblemException(422, 'email-needed', 'Your email is needed', 'Paystack sends your receipt by email. Enter your email address to pay.');
        }
        $response = $this->http->timeout(15)->withToken($c['credentials']['secret_key'])->acceptJson()
            ->post('https://api.paystack.co/transaction/initialize', [
                'email' => $request->email,
                'amount' => $request->amountMinor,
                'currency' => $request->currency,
                'reference' => $request->reference,
                'callback_url' => $request->returnUrl,
                'metadata' => ['description' => $request->description, 'cancel_action' => $request->cancelUrl],
            ]);
        $url = $response->json('data.authorization_url');
        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new ProblemException(502, 'payment-provider', 'Paystack didn’t start the payment', 'Paystack didn’t accept the payment just now. Try again, or pay by EFT.');
        }

        return new PaymentStart($url);
    }

    public function verify(array $c, string $reference, ?string $providerReference): PaymentResult
    {
        $response = $this->http->timeout(15)->withToken($c['credentials']['secret_key'])->acceptJson()
            ->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference));

        return self::result($reference, (array) $response->json('data'));
    }

    public function notification(array $c, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        $expected = hash_hmac('sha512', $rawBody, $c['credentials']['secret_key']);
        if (! hash_equals($expected, (string) ($headers['x-paystack-signature'] ?? ''))) {
            return null;
        }
        $body = json_decode($rawBody, true);
        $data = is_array($body) && is_array($body['data'] ?? null) ? $body['data'] : [];
        $reference = (string) ($data['reference'] ?? '');

        return $reference === '' ? null : self::result($reference, $data);
    }

    public function lookup(array $fields, string $rawBody): array
    {
        $body = json_decode($rawBody, true);
        $reference = is_array($body) && is_array($body['data'] ?? null) ? (string) ($body['data']['reference'] ?? '') : '';

        return $reference === '' ? [] : ['reference' => $reference];
    }

    /** @param array<array-key, mixed> $data */
    private static function result(string $reference, array $data): PaymentResult
    {
        $status = match ($data['status'] ?? '') {
            'success' => PaymentResult::PAID,
            'failed', 'abandoned', 'reversed' => PaymentResult::FAILED,
            default => PaymentResult::PENDING,
        };

        return new PaymentResult($reference, $status, (int) ($data['amount'] ?? 0), isset($data['id']) ? (string) $data['id'] : null);
    }
}
