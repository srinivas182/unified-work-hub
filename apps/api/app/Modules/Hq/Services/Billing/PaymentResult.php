<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

/** What a payment provider said about one charge (Sprint 29C). */
final readonly class PaymentResult
{
    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const PENDING = 'pending';

    /**
     * @param  'paid'|'failed'|'pending'  $status
     * @param  string|null  $token  a reusable card or mandate token, when the provider gave one
     * @param  string|null  $label  "Visa •••• 4081, expires 11/28"
     * @param  bool  $needsApproval  the bank wants the cardholder to approve it (3-D Secure): paying on the page fixes it
     * @param  string|null  $expires  the saved card's expiry month, "2028-11"
     */
    public function __construct(
        public string $status,
        public int $amountMinor,
        public ?string $providerRef = null,
        public ?string $token = null,
        public ?string $label = null,
        public ?string $failure = null,
        public bool $needsApproval = false,
        public ?string $expires = null,
    ) {}
}
