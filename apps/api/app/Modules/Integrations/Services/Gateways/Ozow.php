<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services\Gateways;

use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\Factory as Http;

/**
 * Ozow instant EFT (Sprint 56B): a payment request signed with HashCheck (SHA-512 of the
 * fields in Ozow's order plus the private key, lower-cased). Ozow's notification is never
 * trusted alone: the result is always read back from Ozow's API with the API key.
 */
final readonly class Ozow implements Gateway
{
    private const API = 'https://api.ozow.com';

    public function __construct(private Http $http) {}

    /** @return list<string> */
    public function currencies(): array
    {
        return ['ZAR'];
    }

    public function start(array $c, PaymentRequest $request): PaymentStart
    {
        $siteCode = (string) ($c['settings']['site_code'] ?? $c['credentials']['site_code'] ?? '');
        $fields = [
            'SiteCode' => $siteCode,
            'CountryCode' => 'ZA',
            'CurrencyCode' => 'ZAR',
            'Amount' => number_format($request->amountMinor / 100, 2, '.', ''),
            'TransactionReference' => $request->reference,
            'BankReference' => mb_substr(preg_replace('/[^A-Za-z0-9 ]/', '', $request->reference) ?? '', -20),
            'CancelUrl' => $request->cancelUrl,
            'ErrorUrl' => $request->cancelUrl,
            'SuccessUrl' => $request->returnUrl,
            'NotifyUrl' => $request->notifyUrl,
            'IsTest' => $c['mode'] === 'test' ? 'true' : 'false',
        ];
        $fields['HashCheck'] = self::hash($fields, $c['credentials']['private_key']);
        $response = $this->http->timeout(15)->withHeaders(['ApiKey' => $c['credentials']['api_key']])->acceptJson()
            ->post(self::API.'/PostPaymentRequest', $fields);
        $url = $response->json('url');
        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new ProblemException(502, 'payment-provider', 'Ozow didn’t start the payment', 'Ozow didn’t accept the payment just now. Try again, or pay by EFT.');
        }
        $id = $response->json('paymentRequestId');

        return new PaymentStart($url, is_string($id) ? $id : null);
    }

    public function verify(array $c, string $reference, ?string $providerReference): PaymentResult
    {
        $siteCode = (string) ($c['settings']['site_code'] ?? $c['credentials']['site_code'] ?? '');
        $response = $this->http->timeout(15)->withHeaders(['ApiKey' => $c['credentials']['api_key']])->acceptJson()
            ->get(self::API.'/GetTransactionByReference', ['siteCode' => $siteCode, 'transactionReference' => $reference, 'isTest' => $c['mode'] === 'test' ? 'true' : 'false']);
        $rows = $response->successful() ? (array) $response->json() : [];
        $row = collect(array_is_list($rows) ? $rows : [$rows])->first(fn ($r): bool => is_array($r) && ($r['transactionReference'] ?? $r['TransactionReference'] ?? '') === $reference);
        if (! is_array($row)) {
            return new PaymentResult($reference, PaymentResult::PENDING, 0);
        }
        $status = match (strtolower((string) ($row['status'] ?? $row['Status'] ?? ''))) {
            'complete' => PaymentResult::PAID,
            'cancelled', 'error', 'abandoned' => PaymentResult::FAILED,
            default => PaymentResult::PENDING,
        };
        $id = $row['transactionId'] ?? $row['TransactionId'] ?? null;

        return new PaymentResult($reference, $status, (int) round((float) ($row['amount'] ?? $row['Amount'] ?? 0) * 100), is_string($id) ? $id : null);
    }

    public function notification(array $c, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        $reference = (string) ($fields['TransactionReference'] ?? '');

        return $reference === '' ? null : $this->verify($c, $reference, null);
    }

    public function lookup(array $fields, string $rawBody): array
    {
        return isset($fields['TransactionReference']) ? ['reference' => $fields['TransactionReference']] : [];
    }

    /** @param array<string, string> $fields in Ozow's order */
    public static function hash(array $fields, string $privateKey): string
    {
        return hash('sha512', strtolower(implode('', $fields).$privateKey));
    }
}
