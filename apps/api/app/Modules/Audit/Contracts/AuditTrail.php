<?php

declare(strict_types=1);

namespace App\Modules\Audit\Contracts;

/**
 * Records who did what, and when (ADR-0020). Published for every module.
 *
 * Call it inside the same transaction as the change, so a change is never
 * saved without its audit event. The actor, IP address and device come from
 * the current request unless given. Values under sensitive keys (passwords,
 * tokens, secrets) are replaced with "[hidden]".
 */
interface AuditTrail
{
    /**
     * @param  string  $action  `module.subject.verb`, declared in the module's `audit_events`.
     * @param  array<string, mixed>  $changes  e.g. ['before' => [...], 'after' => [...]].
     */
    public function record(
        string $action,
        ?string $subjectType = null,
        ?string $subjectId = null,
        ?string $companyId = null,
        array $changes = [],
        ?string $actorId = null,
        ?string $actorName = null,
    ): void;

    /**
     * When each of these actions first happened in a company, and what it
     * recorded (Sprint 27C: a new company's first steps).
     *
     * @param  list<string>  $actions
     * @return array<string, array{at: string, changes: array<string, mixed>}>
     */
    public function firsts(string $companyId, array $actions): array;
}
