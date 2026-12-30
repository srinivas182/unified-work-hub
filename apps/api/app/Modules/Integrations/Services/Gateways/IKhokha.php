<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services\Gateways;

use App\Modules\Integrations\Catalogue\IKhokha as IKhokhaKeys;
use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\Factory as Http;

/**
 * iKhokha iK Pay API (Sprint 56B): a signed payment link for the exact amount. The
 * callback is never trusted alone: the status is read back from iKhokha (signed request).
 */
final readonly class IKhokha implements Gateway
{
    public function __construct(private Http $http) {}

    /** @return list<string> */
    public function currencies(): array
    {
        return ['ZAR'];
    }

    public function start(array $c, PaymentRequest $request): PaymentStart
    {
        $path = '/public-api/v1/api/payment';
        $body = (string) json_encode([
            'entityID' => self::value($c, 'entity_id'),
            'externalEntityID' => self::value($c, 'entity_id'),
            'amount' => $request->amountMinor,
            'currency' => 'ZAR',
            'requesterUrl' => $request->returnUrl,
            'mode' => $c['mode'] === 'test' ? 'test' : 'live',
            'description' => mb_substr($request->description, 0, 100),
            'externalTransactionID' => $request->reference,
            'urls' => [
                'callbackUrl' => $request->notifyUrl,
                'successPageUrl' => $request->returnUrl,
                'failurePageUrl' => $request->cancelUrl,
                'cancelUrl' => $request->cancelUrl,
            ],
        ], JSON_UNESCAPED_SLASHES);
        $response = $this->http->timeout(15)->withHeaders($this->headers($c, $path, $body))->withBody($body, 'application/json')->post(IKhokhaKeys::BASE.$path);
        $url = $response->json('paylinkUrl');
        $id = $response->json('paylinkID');
        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new ProblemException(502, 'payment-provider', 'iKhokha didn’t start the payment', 'iKhokha didn’t accept the payment just now. Try again, or pay by EFT.');
        }

        return new PaymentStart($url, is_string($id) ? $id : null);
    }

    public function verify(array $c, string $reference, ?string $providerReference): PaymentResult
    {
        $path = $providerReference !== null && $providerReference !== ''
            ? '/public-api/v1/api/getStatus/'.rawurlencode($providerReference)
            : '/public-api/v1/api/getStatus/external?'.http_build_query(['externalReference' => $reference]);
        $response = $this->http->timeout(15)->withHeaders($this->headers($c, $path, ''))->acceptJson()->get(IKhokhaKeys::BASE.$path);
        $data = $response->successful() ? (array) $response->json() : [];
        $external = (string) ($data['externalTransactionID'] ?? $data['externalReference'] ?? $reference);
        if ($external !== $reference) {
            return new PaymentResult($reference, PaymentResult::PENDING, 0);
        }
        $status = match (strtoupper((string) ($data['status'] ?? ''))) {
            'SUCCESS', 'PAID', 'COMPLETED', 'APPROVED' => PaymentResult::PAID,
            'FAILURE', 'FAILED', 'CANCELLED', 'DECLINED', 'EXPIRED' => PaymentResult::FAILED,
            default => PaymentResult::PENDING,
        };
        $amount = (int) ($data['amount'] ?? 0);

        return new PaymentResult($reference, $status, $amount, $providerReference);
    }

    public function notification(array $c, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        $body = json_decode($rawBody, true);
        $reference = is_array($body) ? (string) ($body['externalTransactionID'] ?? '') : '';
        $paylink = is_array($body) ? (string) ($body['paylinkID'] ?? '') : '';

        return $reference === '' ? null : $this->verify($c, $reference, $paylink !== '' ? $paylink : null);
    }

    public function lookup(array $fields, string $rawBody): array
    {
        $body = json_decode($rawBody, true);

        return is_array($body) ? array_filter(['reference' => (string) ($body['externalTransactionID'] ?? ''), 'provider_reference' => (string) ($body['paylinkID'] ?? '')]) : [];
    }

    /**
     * @param  array{credentials: array<string, string>, settings: array<string, mixed>}  $c
     * @return array<string, string>
     */
    private function headers(array $c, string $path, string $body): array
    {
        return ['IK-APPID' => self::value($c, 'app_id'), 'IK-SIGN' => IKhokhaKeys::sign($path, $body, $c['credentials']['app_secret'])];
    }

    /** @param array{credentials: array<string, string>, settings: array<string, mixed>} $c */
    private static function value(array $c, string $key): string
    {
        return (string) ($c['settings'][$key] ?? $c['credentials'][$key] ?? '');
    }
}
