<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Data;

/** One page of new mail and where to carry on next time. */
final readonly class FetchBatch
{
    /** @param list<FetchedEmail> $emails */
    public function __construct(public array $emails, public ?string $cursor, public bool $more) {}
}
