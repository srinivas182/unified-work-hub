<?php

declare(strict_types=1);

namespace App\Modules\Identity\Roles;

/** A role that has been checked as safe for one person to give in one place. */
final readonly class AssignableRole
{
    /** @param list<string> $permissions */
    public function __construct(
        public string $key,
        public ?string $roleId,
        public string $level,
        public array $permissions,
    ) {}

    public function isGroupLevel(): bool
    {
        return $this->level === SystemRole::LEVEL_GROUP;
    }
}
