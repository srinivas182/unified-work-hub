<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services\Billing;

/**
 * Where subscription money comes from (Sprint 29C, ADR-0076). Cards go to
 * the provider's own page the first time; after that the saved token is
 * charged. Debit orders start with the provider's mandate page.
 */
interface PaymentProvider
{
    /** Whether this way of paying can be used right now. */
    public function supports(string $method): bool;

    /** The provider's page where the customer pays (and the card is saved). */
    public function checkout(string $method, string $reference, int $amountMinor, string $email, string $returnUrl): string;

    /** What happened to a payment started with checkout(). */
    public function verify(string $method, string $reference): PaymentResult;

    /**
     * Charges a saved card or mandate, with no one present. The reference is
     * unique per attempt and is sent as the provider's idempotency key, so
     * sending the same attempt twice never charges twice. When the provider
     * can't be reached the result is PENDING (it may have gone through), and
     * the charge is checked again later with verify().
     */
    public function charge(string $method, string $token, string $reference, int $amountMinor, string $email): PaymentResult;

    /** Gives back a small card-check charge. */
    public function refund(string $reference): void;

    /**
     * A signed notification from the provider. Null only when the signature
     * is wrong; events we don't act on come back as ProviderEvent::ignored().
     *
     * @param  array<string, string>  $headers  lower-case names
     */
    public function notification(string $rawBody, array $headers): ?ProviderEvent;
}
