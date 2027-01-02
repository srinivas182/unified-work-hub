<?php

declare(strict_types=1);

namespace App\Support\Security;

/** An email was not sent to made-up addresses (ReservedAddressGuard); test servers keep a copy to look at. */
final readonly class ReservedRecipientsSkipped
{
    /** @param list<string> $to */
    public function __construct(public array $to, public string $subject, public string $body) {}
}
