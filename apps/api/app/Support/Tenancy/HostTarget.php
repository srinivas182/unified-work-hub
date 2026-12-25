<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/**
 * What a web address points at in this cell: a group, the company when it is
 * a company's own address, and whether HQ has suspended the workspace.
 */
final readonly class HostTarget
{
    public function __construct(
        public string $groupId,
        public ?string $companyId = null,
        public bool $suspended = false,
        // Quarantined by HQ (Sprint 31C): people can sign in and look, but not change anything.
        public bool $readOnly = false,
        // Moving to another cell (Sprint 47A-2): "moving" is read-only for minutes; "moved" means ask again.
        public ?string $move = null,
    ) {}
}
