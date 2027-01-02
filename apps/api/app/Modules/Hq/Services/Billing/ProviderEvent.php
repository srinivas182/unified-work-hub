<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

/**
 * A genuine (signature-checked) message from a payment provider about a
 * subscription payment: it went through, was refunded, or the customer's
 * bank disputed it (a chargeback). Anything else is "ignored" but still
 * answered with 200, so the provider doesn't keep resending it.
 */
final readonly class ProviderEvent
{
    public const PAID = 'paid';

    public const REFUNDED = 'refunded';

    public const DISPUTED = 'disputed';

    public const IGNORED = 'ignored';

    /**
     * @param  'paid'|'refunded'|'disputed'|'ignored'  $kind
     * @param  string|null  $reference  our reference (the invoice id, with "-aN" for a retry)
     * @param  string|null  $providerRef  the provider's own payment id
     * @param  int  $amountMinor  for a refund: how much was given back in total
     */
    public function __construct(
        public string $kind,
        public ?string $reference = null,
        public ?string $providerRef = null,
        public int $amountMinor = 0,
    ) {}

    public static function ignored(): self
    {
        return new self(self::IGNORED);
    }
}
