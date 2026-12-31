<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

use App\Modules\Hq\Services\PlatformSettings;

/**
 * Which provider takes a payment (Sprint 29C; a choice of provider in 57F). On test (the
 * default) no money moves and no keys are needed. On live, cards go through the provider HQ
 * chose in Our invoices (Paystack or Stripe; Stripe's test keys move no real money either);
 * debit orders go live once a provider is chosen (Stitch or Netcash) and its adapter is added.
 */
final readonly class Payments
{
    public function __construct(private PlatformSettings $settings, private PaystackProvider $paystack, private StripeProvider $stripe, private TestProvider $test) {}

    public function live(): bool
    {
        return $this->settings->value('billing.mode') === 'live';
    }

    public function for(string $method): ?PaymentProvider
    {
        $provider = $this->live() ? $this->chosen() : $this->test;

        return $provider->supports($method) ? $provider : null;
    }

    /** @return list<string> */
    public function methods(): array
    {
        return array_values(array_filter(['card', 'debit_order'], fn (string $m): bool => $this->for($m) !== null));
    }

    public function name(): string
    {
        return $this->live() ? $this->chosenKey() : 'test';
    }

    /** The provider that handles a signed notification from it (webhooks name themselves). */
    public function byName(string $name): ?PaymentProvider
    {
        return match ($name) {
            'paystack' => $this->paystack,
            'stripe' => $this->stripe,
            default => null,
        };
    }

    private function chosenKey(): string
    {
        return $this->settings->value('billing.provider') === 'stripe' ? 'stripe' : 'paystack';
    }

    private function chosen(): PaymentProvider
    {
        return $this->chosenKey() === 'stripe' ? $this->stripe : $this->paystack;
    }
}
