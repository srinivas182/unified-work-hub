<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Data;

/** Published view of a group for other modules. */
final readonly class GroupSummary
{
    /**
     * @param  array<string, string>  $companies  Company id => name.
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $slug,
        public string $primaryHost,
        public array $companies,
    ) {}

    public function workspaceUrl(): string
    {
        return 'https://'.$this->primaryHost;
    }
}
