<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services\Gateways;

use App\Modules\Integrations\Catalogue\PayFast as PayFastKeys;
use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;
use Illuminate\Http\Client\Factory as Http;

/** Payfast (Sprint 22D): signed redirect; a notification counts only when signed and Payfast confirms it. */
final readonly class PayFast implements Gateway
{
    public function __construct(private Http $http) {}

    /** @return list<string> */
    public function currencies(): array
    {
        return ['ZAR'];
    }

    public function start(array $c, PaymentRequest $request): PaymentStart
    {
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
        $fields['signature'] = PayFastKeys::formSignature($fields, $c['credentials']['passphrase'] ?? null);

        return new PaymentStart(self::host($c['mode']).'/eng/process?'.http_build_query($fields));
    }

    public function verify(array $c, string $reference, ?string $providerReference): PaymentResult
    {
        return new PaymentResult($reference, PaymentResult::PENDING, 0); // Payfast answers by notification only
    }

    public function notification(array $c, array $fields, string $rawBody, array $headers): ?PaymentResult
    {
        $signature = (string) ($fields['signature'] ?? '');
        if (! hash_equals(PayFastKeys::formSignature($fields, $c['credentials']['passphrase'] ?? null), $signature)) {
            return null;
        }
        $check = $this->http->timeout(15)->asForm()->post(self::host($c['mode']).'/eng/query/validate', $fields);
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

    public function lookup(array $fields, string $rawBody): array
    {
        return isset($fields['m_payment_id']) ? ['reference' => $fields['m_payment_id']] : [];
    }

    private static function host(string $mode): string
    {
        return $mode === 'test' ? 'https://sandbox.payfast.co.za' : 'https://www.payfast.co.za';
    }
}
