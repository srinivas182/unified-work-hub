<?php

declare(strict_types=1);

namespace App\Modules\Work\Contracts;

/**
 * What other modules need to judge and summarise a job without seeing its
 * tables: its type and priority (to pick a time target) and what happened last
 * (for escalation summaries). Read without a person's access checks, so only
 * background work for the same workspace may use it.
 */
final readonly class JobBrief
{
    public function __construct(
        public string $id,
        public string $companyId,
        public string $reference,
        public string $title,
        public string $typeKey,
        public string $status,
        public string $statusName,
        public string $statusCategory,
        public string $priority,
        public ?string $ownerId,
        public string $createdAt,
        public ?string $lastActivityAt,
        public ?string $lastComment,
        public ?string $client,
        /** @var array<string, mixed> */
        public array $customFields = [],
        public ?string $sourceModule = null,
    ) {}
}
