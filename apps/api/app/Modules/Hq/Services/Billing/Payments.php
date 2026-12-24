<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

use App\Modules\Hq\Services\PlatformSettings;

/**
 * Which provider takes a payment (Sprint 29C). On test (the default) no money
 * moves. On live, cards go through Paystack; debit orders go live once a
 * provider is chosen (Stitch or Netcash) and its adapter is added.
 */
final readonly class Payments
{
    public function __construct(private PlatformSettings $settings, private PaystackProvider $paystack, private TestProvider $test) {}

    public function live(): bool
    {
        return $this->settings->value('billing.mode') === 'live';
    }

    public function for(string $method): ?PaymentProvider
    {
        $provider = $this->live() ? $this->paystack : $this->test;

        return $provider->supports($method) ? $provider : null;
    }

    /** @return list<string> */
    public function methods(): array
    {
        return array_values(array_filter(['card', 'debit_order'], fn (string $m): bool => $this->for($m) !== null));
    }

    public function name(): string
    {
        return $this->live() ? 'paystack' : 'test';
    }
}
