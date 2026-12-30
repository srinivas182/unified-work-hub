<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services\Gateways;

use App\Modules\Integrations\Catalogue\PayPal as PayPalKeys;
use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\Factory as Http;

/**
 * PayPal Orders v2 (Sprint 56B): an order for the exact amount; when the payer comes
 * back the order is captured and its status read from PayPal itself, so no webhook
 * is trusted. Only for currencies PayPal takes (not rand).
 */
final readonly class PayPal implements Gateway
{
    public function __construct(private Http $http) {}

    /** @return list<string> */
    public function currencies(): array
    {
        return PayPalKeys::CURRENCIES;
    }

    public function start(array $c, PaymentRequest $request): PaymentStart
    {
        $currency = strtoupper($request->currency);
        if (! in_array($currency, PayPalKeys::CURRENCIES, true)) {
            throw new ProblemException(422, 'currency', 'PayPal doesn’t take this currency', 'Choose another way to pay, or pay by EFT.');
        }
        $value = $currency === 'JPY' || $currency === 'HUF' || $currency === 'TWD'
            ? (string) intdiv($request->amountMinor, 100)
            : number_format($request->amountMinor / 100, 2, '.', '');
        $response = $this->http->timeout(20)->withToken($this->token($c))->acceptJson()
            ->withHeaders(['PayPal-Request-Id' => $request->reference])
            ->post(PayPalKeys::base($c['mode']).'/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $request->reference,
                    'custom_id' => $request->reference,
                    'description' => mb_substr($request->description, 0, 127),
                    'amount' => ['currency_code' => $currency, 'value' => $value],
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    'return_url' => $request->returnUrl,
                    'cancel_url' => $request->cancelUrl,
                    'user_action' => 'PAY_NOW',
                    'shipping_preference' => 'NO_SHIPPING',
                ]]],
            ]);
        $id = $response->json('id');
        $url = collect((array) $response->json('links'))->first(fn ($l): bool => is_array($l) && in_array($l['rel'] ?? '', ['payer-action', 'approve'], true))['href'] ?? null;
        if (! $response->successful() || ! is_string($id) || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new ProblemException(502, 'payment-provider', 'PayPal didn’t start the payment', 'PayPal didn’t accept the payment just now. Try again, or pay by EFT.');
        }

        return new PaymentStart($url, $id);
    }

    public function verify(array $c, string $reference, ?string $providerReference): PaymentResult
    {
        if ($providerReference === null || $providerReference === '') {
            return new PaymentResult($reference, PaymentResult::PENDING, 0);
        }
        $base = PayPalKeys::base($c['mode']).'/v2/checkout/orders/'.rawurlencode($providerReference);
        $token = $this->token($c);
        $order = (array) $this->http->timeout(20)->withToken($token)->acceptJson()->get($base)->json();
        if (($order['status'] ?? '') === 'APPROVED') {
            $order = (array) $this->http->timeout(20)->withToken($token)->acceptJson()
                ->withHeaders(['PayPal-Request-Id' => $reference.'-capture'])->withBody('{}', 'application/json')->post($base.'/capture')->json();
        }
        $unit = (array) ($order['purchase_units'][0] ?? []);
        if (($unit['custom_id'] ?? $unit['reference_id'] ?? '') !== $reference) {
            return new PaymentResult($reference, PaymentResult::PENDING, 0);
        }
        $capture = (array) ($unit['payments']['captures'][0] ?? []);
        $status = match (true) {
            ($order['status'] ?? '') === 'COMPLETED' && ($capture['status'] ?? '') === 'COMPLETED' => PaymentResult::PAID,
            in_array($order['status'] ?? '', ['VOIDED'], true), in_array($capture['status'] ?? '', ['DECLINED', 'FAILED'], true) => PaymentResult::FAILED,
            default => PaymentResult::PENDING,
        };
        $amount = (array) ($capture['amount'] ?? $unit['amount'] ?? []);
        $currency = (string) ($amount['currency_code'] ?? '');
        $minor = in_array($currency, ['JPY', 'HUF', 'TWD'], true) ? (int) $amount['value'] * 100 : (int) round((float) ($amount['value'] ?? 0) * 100);

        return new PaymentResult($reference, $status, $minor, isset($capture['id']) ? (string) $capture['id'] : $providerReference);
    }

    public function notification(array $c, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        return null; // Captured and checked with PayPal when the payer comes back; webhooks aren't needed.
    }

    public function lookup(array $fields, string $rawBody): array
    {
        return [];
    }

    /** @param array{mode: string, credentials: array<string, string>, settings: array<string, mixed>} $c */
    private function token(array $c): string
    {
        $response = $this->http->timeout(15)->asForm()->withBasicAuth((string) ($c['settings']['client_id'] ?? $c['credentials']['client_id'] ?? ''), $c['credentials']['client_secret'])
            ->post(PayPalKeys::base($c['mode']).'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        $token = $response->json('access_token');

        return is_string($token) ? $token : throw new ProblemException(502, 'payment-provider', 'PayPal isn’t answering', 'PayPal didn’t accept the connection just now. Try again, or pay by EFT.');
    }
}
