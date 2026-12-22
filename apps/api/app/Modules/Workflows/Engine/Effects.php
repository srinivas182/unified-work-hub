<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Engine;

/** What a step does to the world. Live runs act; test runs only describe. */
interface Effects
{
    /**
     * In a test run, the assumed result of something a live run would wait for; null = wait for real.
     *
     * @param  array<string, mixed>  $step
     */
    public function simulated(string $kind, array $step): ?string;

    public function createTask(string $title, ?string $ownerId, ?\DateTimeInterface $dueAt, string $priority): string;

    public function askApproval(string $subjectType, string $title, ?int $amount, ?string $details): string;

    /** @return string sent | no_conversation | window_closed | failed */
    public function tellClient(string $text): string;

    /**
     * @param  list<string>  $userIds
     * @param  list<string>  $lines
     */
    public function notify(array $userIds, string $subject, array $lines): void;

    public function handOver(string $ownerId): void;

    public function createInCompany(string $companyId, string $title, string $description, ?string $ownerId): string;
}
