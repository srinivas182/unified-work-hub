<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

use App\Modules\Hq\Services\PlatformSettings;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;

/**
 * Card payments through Paystack (Sprint 29C), with the secret key set in HQ.
 * The first payment happens on Paystack's page, which saves the card; later
 * charges use the saved authorisation. Every result is checked with Paystack,
 * never taken from the browser; the webhook is signed with HMAC-SHA512.
 */
final readonly class PaystackProvider implements PaymentProvider
{
    private const API = 'https://api.paystack.co';

    public function __construct(private Http $http, private PlatformSettings $settings) {}

    public function supports(string $method): bool
    {
        return $method === 'card' && $this->secret() !== '';
    }

    public function checkout(string $method, string $reference, int $amountMinor, string $email, string $returnUrl): string
    {
        $r = $this->request()->post(self::API.'/transaction/initialize', [
            'email' => $email, 'amount' => $amountMinor, 'currency' => 'ZAR', 'reference' => $reference, 'callback_url' => $returnUrl, 'channels' => ['card'],
        ]);
        $url = $r->json('data.authorization_url');
        if (! $r->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new ProblemException(502, 'payment-provider', 'Paystack didn’t start the payment', 'Paystack didn’t answer just now. Try again in a minute.');
        }

        return $url;
    }

    public function verify(string $method, string $reference): PaymentResult
    {
        try {
            $r = $this->request()->get(self::API.'/transaction/verify/'.rawurlencode($reference));
        } catch (ConnectionException) {
            return new PaymentResult(PaymentResult::PENDING, 0);
        }

        return $this->result((array) $r->json('data'));
    }

    public function charge(string $method, string $token, string $reference, int $amountMinor, string $email): PaymentResult
    {
        try {
            $r = $this->request()->post(self::API.'/transaction/charge_authorization', [
                'email' => $email, 'amount' => $amountMinor, 'currency' => 'ZAR', 'authorization_code' => $token, 'reference' => $reference,
            ]);
        } catch (ConnectionException) {
            return new PaymentResult(PaymentResult::PENDING, 0); // it may have gone through: checked again later
        }
        if ($r->serverError()) {
            return new PaymentResult(PaymentResult::PENDING, 0);
        }
        // Paystack refuses a reference it has seen: this attempt was already sent, so ask what happened to it.
        if (! $r->successful() && str_contains(strtolower((string) $r->json('message')), 'duplicate')) {
            return $this->verify($method, $reference);
        }
        $data = (array) $r->json('data');
        if (in_array($data['status'] ?? null, ['paused', 'send_otp', 'send_pin', 'open_url'], true)) {
            return new PaymentResult(PaymentResult::FAILED, 0, isset($data['reference']) ? (string) $data['reference'] : null,
                failure: 'Your bank wants you to approve this payment.', needsApproval: true);
        }

        return $this->result($data);
    }

    public function refund(string $reference): void
    {
        $this->request()->post(self::API.'/refund', ['transaction' => $reference]);
    }

    public function notification(string $rawBody, array $headers): ?ProviderEvent
    {
        $secret = $this->secret();
        if ($secret === '' || ! hash_equals(hash_hmac('sha512', $rawBody, $secret), $headers['x-paystack-signature'] ?? '')) {
            return null;
        }
        $body = json_decode($rawBody, true);
        $data = is_array($body) && is_array($body['data'] ?? null) ? $body['data'] : [];
        $text = fn (mixed $v): ?string => is_string($v) && $v !== '' ? $v : null;

        return match (is_array($body) ? ($body['event'] ?? null) : null) {
            'charge.success' => $text($data['reference'] ?? null) !== null ? new ProviderEvent(ProviderEvent::PAID, $text($data['reference']), $text($data['reference'])) : ProviderEvent::ignored(),
            'refund.processed' => new ProviderEvent(ProviderEvent::REFUNDED, $text($data['transaction_reference'] ?? null), $text($data['transaction_reference'] ?? null), (int) ($data['amount'] ?? 0)),
            'charge.dispute.create' => new ProviderEvent(ProviderEvent::DISPUTED, $text($data['transaction']['reference'] ?? null), $text($data['transaction']['reference'] ?? null),
                (int) ($data['transaction']['amount'] ?? 0)),
            default => ProviderEvent::ignored(),
        };
    }

    /** @param  array<array-key, mixed>  $data */
    private function result(array $data): PaymentResult
    {
        $status = match ($data['status'] ?? '') {
            'success' => PaymentResult::PAID,
            'failed', 'abandoned', 'reversed' => PaymentResult::FAILED,
            default => PaymentResult::PENDING,
        };
        $auth = is_array($data['authorization'] ?? null) ? $data['authorization'] : [];
        $reusable = ($auth['reusable'] ?? false) === true && is_string($auth['authorization_code'] ?? null);
        $brand = ucfirst(trim((string) ($auth['brand'] ?? $auth['card_type'] ?? 'Card')));
        $label = $reusable ? sprintf('%s •••• %s, expires %s/%s', $brand, (string) ($auth['last4'] ?? ''), (string) ($auth['exp_month'] ?? ''), substr((string) ($auth['exp_year'] ?? ''), -2)) : null;
        $failure = $status === PaymentResult::FAILED ? mb_substr((string) ($data['gateway_response'] ?? 'The bank declined it.'), 0, 200) : null;

        $month = (int) ($auth['exp_month'] ?? 0);
        $year = (int) ($auth['exp_year'] ?? 0);

        return new PaymentResult($status, (int) ($data['amount'] ?? 0), isset($data['reference']) ? (string) $data['reference'] : null,
            $reusable ? (string) $auth['authorization_code'] : null, $label, $failure,
            expires: $reusable && $month >= 1 && $month <= 12 && $year > 2000 ? sprintf('%04d-%02d', $year, $month) : null);
    }

    private function request(): PendingRequest
    {
        return $this->http->timeout(20)->withToken($this->secret())->acceptJson();
    }

    private function secret(): string
    {
        return $this->settings->value('paystack.secret_key');
    }
}
