<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Test payments (Sprint 29C): every step of paying works on staging and in
 * demos, and no money moves. "Checkout" comes straight back as paid with a
 * test card or test bank mandate. A token containing "decline" fails, so the
 * retry and debit-order path can be tried too.
 */
final readonly class TestProvider implements PaymentProvider
{
    public function __construct(private Cache $cache) {}

    public function supports(string $method): bool
    {
        return in_array($method, ['card', 'debit_order'], true);
    }

    public function checkout(string $method, string $reference, int $amountMinor, string $email, string $returnUrl): string
    {
        $this->cache->put('test-payment:'.$reference, $amountMinor, 3600);

        return $returnUrl.(str_contains($returnUrl, '?') ? '&' : '?').http_build_query(['reference' => $reference, 'test' => 1]);
    }

    public function verify(string $method, string $reference): PaymentResult
    {
        // Redis gives numbers back as text ("488800"); the array cache in tests keeps them as numbers.
        $stored = $this->cache->get('test-payment:'.$reference);
        $amount = is_numeric($stored) ? (int) $stored : null;
        if ($amount === null) {
            return new PaymentResult(PaymentResult::PENDING, 0);
        }

        return $method === 'debit_order'
            ? new PaymentResult(PaymentResult::PAID, $amount, 'test-'.$reference, 'test-mandate-'.$reference, 'Test bank •••• 1234')
            : new PaymentResult(PaymentResult::PAID, $amount, 'test-'.$reference, 'test-card-'.$reference, 'Test card •••• 4242, expires 12/30');
    }

    public function charge(string $method, string $token, string $reference, int $amountMinor, string $email): PaymentResult
    {
        return str_contains($token, 'decline')
            ? new PaymentResult(PaymentResult::FAILED, 0, failure: 'Declined by the bank (test).')
            : new PaymentResult(PaymentResult::PAID, $amountMinor, 'test-'.$reference);
    }

    public function refund(string $reference): void {}

    public function notification(string $rawBody, array $headers): ?string
    {
        return null;
    }
}
