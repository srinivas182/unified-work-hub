<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services\Gateways;

use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;
use App\Support\Http\ProblemException;

/**
 * Netcash Pay Now (Sprint 56B). Netcash's notification carries no signature, so each
 * payment carries its own proof: an HMAC of our reference and amount, keyed with the
 * service key, sent as Extra1 (m4) and echoed back by Netcash. A notification counts
 * only when that proof, the reference and the amount all match.
 */
final readonly class Netcash implements Gateway
{
    /** @return list<string> */
    public function currencies(): array
    {
        return ['ZAR'];
    }

    public function start(array $c, PaymentRequest $request): PaymentStart
    {
        $amount = number_format($request->amountMinor / 100, 2, '.', '');
        $fields = [
            'm1' => $c['credentials']['service_key'],
            'm2' => $this->vendorKey(),
            'p2' => $request->reference,
            'p3' => mb_substr($request->description, 0, 50),
            'p4' => $amount,
            'Budget' => 'N',
            'm4' => self::proof($request->reference, $request->amountMinor, $c['credentials']['service_key']),
            'm5' => $request->returnUrl,
            'm6' => $request->cancelUrl,
        ];
        if ($request->email !== null) {
            $fields['m9'] = $request->email;
        }

        return new PaymentStart('https://paynow.netcash.co.za/site/paynow.aspx?'.http_build_query($fields));
    }

    public function verify(array $c, string $reference, ?string $providerReference): PaymentResult
    {
        return new PaymentResult($reference, PaymentResult::PENDING, 0); // Netcash confirms by notification only
    }

    public function notification(array $c, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        $reference = (string) ($fields['Reference'] ?? '');
        $minor = (int) round((float) str_replace(',', '.', (string) ($fields['Amount'] ?? '0')) * 100);
        if ($reference === '' || ! hash_equals(self::proof($reference, $minor, $c['credentials']['service_key']), (string) ($fields['Extra1'] ?? ''))) {
            return null;
        }
        $status = strtolower((string) ($fields['TransactionAccepted'] ?? '')) === 'true' ? PaymentResult::PAID : PaymentResult::FAILED;

        return new PaymentResult($reference, $status, $minor, isset($fields['RequestTrace']) ? (string) $fields['RequestTrace'] : null);
    }

    public function lookup(array $fields, string $rawBody): array
    {
        return isset($fields['Reference']) ? ['reference' => $fields['Reference']] : [];
    }

    public static function proof(string $reference, int $amountMinor, string $serviceKey): string
    {
        return substr(hash_hmac('sha256', $reference.'|'.$amountMinor, $serviceKey), 0, 40);
    }

    /** The platform's Netcash software vendor key (m2), issued by Netcash to the software vendor; kept in config, not code. */
    private function vendorKey(): string
    {
        $key = config('services.netcash.vendor_key');
        if (! is_string($key) || $key === '') {
            // The platform hasn't been given its Netcash vendor key yet: say so to the payer, don't fail.
            throw new ProblemException(503, 'payment-provider', 'Netcash isn’t ready yet', 'Netcash can’t take payments here yet. Pay another way, or by EFT.');
        }

        return $key;
    }
}
