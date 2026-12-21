<?php

declare(strict_types=1);

namespace App\Modules\Calendar\CalendarProviders;

final readonly class ChangeBatch
{
    /** @param list<ExternalChange> $changes */
    public function __construct(public array $changes, public ?string $cursor, public bool $more) {}
}
