<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services;

use App\Modules\Integrations\Catalogue\PayFast;
use App\Modules\Integrations\Contracts\IntegrationConnections;
use App\Modules\Integrations\Contracts\PaymentLinks;
use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\Factory as Http;

/**
 * {@see PaymentLinks} for Paystack and Payfast (Sprint 22D, ADR-0049).
 *
 * - Paystack: a transaction is started for the exact amount; the payer is
 *   sent to Paystack's page; the result is checked with Paystack ("verify")
 *   when they come back, and from Paystack's signed webhook (HMAC-SHA512 with
 *   the secret key).
 * - Payfast: the payer goes to Payfast with a signed form; Payfast's
 *   notification is accepted only when its signature matches and Payfast
 *   itself confirms it ("validate").
 *
 * Keys never leave the server; amounts are always checked against ours.
 */
final readonly class PaymentGateways implements PaymentLinks
{
    public const SUPPORTED = ['paystack', 'payfast'];

    public function __construct(private IntegrationConnections $connections, private Http $http) {}

    public function available(?string $companyId): array
    {
        return array_values(array_filter(self::SUPPORTED, fn (string $p): bool => $this->connections->for($companyId, $p) !== null));
    }

    public function start(?string $companyId, string $provider, PaymentRequest $request): string
    {
        $c = $this->connection($companyId, $provider);
        if ($provider === 'paystack') {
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

            return $url;
        }
        $fields = [
            'merchant_id' => $c['credentials']['merchant_id'],
            'merchant_key' => $c['credentials']['merchant_key'],
            'return_url' => $request->returnUrl,
            'cancel_url' => $request->cancelUrl,
            'notify_url' => $request->notifyUrl,
            'm_payment_id' => $request->reference,
            'amount' => number_format($request->amountMinor / 100, 2, '.', ''),
            'item_name' => mb_substr($request->description, 0, 100),
        ];
        if ($request->email !== null) {
            $fields['email_address'] = $request->email;
        }
        $fields['signature'] = PayFast::formSignature($fields, $c['credentials']['passphrase'] ?? null);

        return $this->payfastHost($c).'/eng/process?'.http_build_query($fields);
    }

    public function verify(?string $companyId, string $provider, string $reference): PaymentResult
    {
        if ($provider !== 'paystack') {
            return new PaymentResult($reference, PaymentResult::PENDING, 0); // Payfast answers by notification only
        }
        $c = $this->connection($companyId, $provider);
        $response = $this->http->timeout(15)->withToken($c['credentials']['secret_key'])->acceptJson()
            ->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference));

        return $this->paystackResult($reference, (array) $response->json('data'));
    }

    public function notification(?string $companyId, string $provider, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        $c = $this->connections->for($companyId, $provider);
        if ($c === null) {
            return null;
        }
        if ($provider === 'paystack') {
            $expected = hash_hmac('sha512', $rawBody, $c['credentials']['secret_key']);
            if (! hash_equals($expected, (string) ($headers['x-paystack-signature'] ?? ''))) {
                return null;
            }
            $body = json_decode($rawBody, true);
            $data = is_array($body) && is_array($body['data'] ?? null) ? $body['data'] : [];
            $reference = (string) ($data['reference'] ?? '');

            return $reference === '' ? null : $this->paystackResult($reference, $data);
        }
        if ($provider !== 'payfast') {
            return null;
        }
        $signature = (string) ($fields['signature'] ?? '');
        if (! hash_equals(PayFast::formSignature($fields, $c['credentials']['passphrase'] ?? null), $signature)) {
            return null;
        }
        // Payfast must confirm the notification is really theirs.
        $check = $this->http->timeout(15)->asForm()->post($this->payfastHost($c).'/eng/query/validate', $fields);
        if (trim($check->body()) !== 'VALID') {
            return null;
        }
        $status = match ($fields['payment_status'] ?? '') {
            'COMPLETE' => PaymentResult::PAID,
            'CANCELLED', 'FAILED' => PaymentResult::FAILED,
            default => PaymentResult::PENDING,
        };

        return new PaymentResult((string) ($fields['m_payment_id'] ?? ''), $status, (int) round((float) ($fields['amount_gross'] ?? 0) * 100), $fields['pf_payment_id'] ?? null);
    }

    /** @param array<array-key, mixed> $data */
    private function paystackResult(string $reference, array $data): PaymentResult
    {
        $status = match ($data['status'] ?? '') {
            'success' => PaymentResult::PAID,
            'failed', 'abandoned', 'reversed' => PaymentResult::FAILED,
            default => PaymentResult::PENDING,
        };

        return new PaymentResult($reference, $status, (int) ($data['amount'] ?? 0), isset($data['id']) ? (string) $data['id'] : null);
    }

    /** @return array{id: string, provider: string, mode: string, credentials: array<string, string>, settings: array<string, mixed>} */
    private function connection(?string $companyId, string $provider): array
    {
        $c = in_array($provider, self::SUPPORTED, true) ? $this->connections->for($companyId, $provider) : null;

        return $c ?? throw new ProblemException(422, 'not-connected', 'Not connected', 'That way of paying isn’t connected. Choose another, or pay by EFT.');
    }

    /** @param array{mode: string} $c */
    private function payfastHost(array $c): string
    {
        return $c['mode'] === 'test' ? 'https://sandbox.payfast.co.za' : 'https://www.payfast.co.za';
    }
}
