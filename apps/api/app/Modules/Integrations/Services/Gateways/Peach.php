<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services\Gateways;

use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Str;

/**
 * Peach Payments Hosted Checkout V2 (Sprint 56B): an access token, then a checkout for
 * the exact amount. Webhooks and the payer's return are never trusted alone: the result
 * is read back from Peach with the checkout ID.
 */
final readonly class Peach implements Gateway
{
    public function __construct(private Http $http) {}

    /** @return list<string> */
    public function currencies(): array
    {
        return ['ZAR', 'USD', 'KES', 'MUR'];
    }

    public function start(array $c, PaymentRequest $request): PaymentStart
    {
        $response = $this->http->timeout(20)->withToken($this->token($c))->acceptJson()
            ->withHeaders(['Referer' => $request->returnUrl])
            ->post(self::checkoutHost($c['mode']).'/v2/checkout', [
                'authentication' => ['entityId' => self::value($c, 'entity_id')],
                'amount' => round($request->amountMinor / 100, 2),
                'currency' => strtoupper($request->currency),
                'merchantTransactionId' => $request->reference,
                'nonce' => Str::random(32),
                'shopperResultUrl' => $request->returnUrl,
                'notificationUrl' => $request->notifyUrl,
            ]);
        $url = $response->json('redirectUrl');
        $id = $response->json('checkoutId');
        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://') || ! is_string($id)) {
            throw new ProblemException(502, 'payment-provider', 'Peach Payments didn’t start the payment', 'Peach Payments didn’t accept the payment just now. Try again, or pay by EFT.');
        }

        return new PaymentStart($url, $id);
    }

    public function verify(array $c, string $reference, ?string $providerReference): PaymentResult
    {
        if ($providerReference === null || $providerReference === '') {
            return new PaymentResult($reference, PaymentResult::PENDING, 0);
        }
        $response = $this->http->timeout(20)->withToken($this->token($c))->acceptJson()
            ->get(self::checkoutHost($c['mode']).'/v2/checkout/'.rawurlencode($providerReference), ['entityId' => self::value($c, 'entity_id')]);
        $data = $response->successful() ? (array) $response->json() : [];
        if (($data['merchantTransactionId'] ?? $reference) !== $reference) {
            return new PaymentResult($reference, PaymentResult::PENDING, 0);
        }
        $code = (string) ($data['result']['code'] ?? $data['resultCode'] ?? '');
        $status = match (true) {
            preg_match('/^(000\.000\.|000\.100\.1|000\.[36])/', $code) === 1 => PaymentResult::PAID,
            preg_match('/^(000\.200|800\.400\.5|100\.400\.500)/', $code) === 1, $code === '' => PaymentResult::PENDING,
            default => PaymentResult::FAILED,
        };
        $paymentId = $data['id'] ?? $data['paymentId'] ?? null;

        return new PaymentResult($reference, $status, (int) round((float) ($data['amount'] ?? 0) * 100), is_string($paymentId) ? $paymentId : $providerReference);
    }

    public function notification(array $c, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        $reference = (string) ($fields['merchantTransactionId'] ?? '');
        $checkout = (string) ($fields['checkoutId'] ?? '');

        return $reference === '' || $checkout === '' ? null : $this->verify($c, $reference, $checkout);
    }

    public function lookup(array $fields, string $rawBody): array
    {
        return array_filter(['reference' => (string) ($fields['merchantTransactionId'] ?? ''), 'provider_reference' => (string) ($fields['checkoutId'] ?? '')]);
    }

    private static function checkoutHost(string $mode): string
    {
        return $mode === 'test' ? 'https://testsecure.peachpayments.com' : 'https://secure.peachpayments.com';
    }

    /** @param array{credentials: array<string, string>, settings: array<string, mixed>} $c */
    private static function value(array $c, string $key): string
    {
        return (string) ($c['settings'][$key] ?? $c['credentials'][$key] ?? '');
    }

    /** @param array{mode: string, credentials: array<string, string>, settings: array<string, mixed>} $c */
    private function token(array $c): string
    {
        $base = $c['mode'] === 'test' ? 'https://sandbox-dashboard.peachpayments.com' : 'https://dashboard.peachpayments.com';
        $response = $this->http->timeout(15)->acceptJson()->post($base.'/api/oauth/token', [
            'clientId' => self::value($c, 'client_id'), 'clientSecret' => $c['credentials']['client_secret'], 'merchantId' => self::value($c, 'merchant_id'),
        ]);
        $token = $response->json('access_token');

        return is_string($token) ? $token : throw new ProblemException(502, 'payment-provider', 'Peach Payments isn’t answering', 'Peach Payments didn’t accept the connection just now. Try again, or pay by EFT.');
    }
}
