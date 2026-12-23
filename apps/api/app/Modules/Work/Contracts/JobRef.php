<?php

declare(strict_types=1);

namespace App\Modules\Work\Contracts;

/** A small, read-only view of a job for other modules. */
final readonly class JobRef
{
    public function __construct(
        public string $id,
        public string $companyId,
        public string $reference,
        public string $title,
        public string $statusName,
        public string $statusCategory,
        public ?string $dueAt = null,
        public ?string $ownerId = null,
        public ?string $lastActivityAt = null,
        /** The client the job is for (Sprint 24B: time on it is billable by default). */
        public ?string $clientId = null,
        /** The project the job is in (Sprint 24A). */
        public ?string $parentId = null,
        /** Sprint 25A: the status key and priority, for boards. */
        public ?string $statusKey = null,
        public ?string $priority = null,
    ) {}

    public function isOpen(): bool
    {
        return in_array($this->statusCategory, ['open', 'active'], true);
    }

    /** @return array{id: string, reference: string, title: string, status_name: string, status_category: string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'title' => $this->title,
            'status_name' => $this->statusName,
            'status_category' => $this->statusCategory,
            'company_id' => $this->companyId,
            'due_at' => $this->dueAt,
            'owner_id' => $this->ownerId,
        ];
    }
}
