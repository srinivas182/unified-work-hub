<?php

declare(strict_types=1);

namespace App\Support\Security\Alerts;

/** A security alert raised on the control plane itself (Sprint 54D); HQ stores and sends it. */
final readonly class SecurityAlertRaised
{
    /** @param array{kind: string, severity: string, summary: string, context: array<string, scalar|null>, group_id: string|null} $alert */
    public function __construct(public string $id, public string $cell, public array $alert) {}
}
