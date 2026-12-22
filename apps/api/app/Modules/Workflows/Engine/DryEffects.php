<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Engine;

/** A test run: nothing happens; approvals, tasks and waits are assumed from the sample. */
final class DryEffects implements Effects
{
    /** @param array{approval?: string, still_open?: bool} $assume */
    public function __construct(private array $assume = []) {}

    /** @param array<string, mixed> $step */
    public function simulated(string $kind, array $step): string
    {
        return match ($kind) {
            'approval' => ($this->assume['approval'] ?? 'approved') === 'rejected' ? 'rejected' : 'approved',
            'timer' => ($this->assume['still_open'] ?? true) ? 'open' : 'closed',
            default => 'done',
        };
    }

    public function createTask(string $title, ?string $ownerId, ?\DateTimeInterface $dueAt, string $priority): string
    {
        return 'test-task';
    }

    public function askApproval(string $subjectType, string $title, ?int $amount, ?string $details): string
    {
        return 'test-approval';
    }

    public function tellClient(string $text): string
    {
        return 'sent';
    }

    public function notify(array $userIds, string $subject, array $lines): void {}

    public function handOver(string $ownerId): void {}

    public function createInCompany(string $companyId, string $title, string $description, ?string $ownerId): string
    {
        return 'test-job';
    }
}
