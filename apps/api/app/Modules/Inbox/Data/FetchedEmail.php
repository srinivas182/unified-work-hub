<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Data;

/** A raw email fetched from a provider, with the provider's own ids. */
final readonly class FetchedEmail
{
    public function __construct(public string $raw, public ?string $threadKey, public ?string $externalId) {}
}
