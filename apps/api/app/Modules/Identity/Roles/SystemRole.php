<?php

declare(strict_types=1);

namespace App\Modules\Identity\Roles;

/**
 * A built-in role. Its permissions come from every module's `role_defaults`,
 * so a new module ships sensible access for existing roles without changes here.
 */
final readonly class SystemRole
{
    public const LEVEL_GROUP = 'group';

    public const LEVEL_COMPANY = 'company';

    public const LEVEL_GUEST = 'guest';

    /**
     * @param  'group'|'company'|'guest'  $level
     * @param  list<string>  $permissions
     */
    public function __construct(
        public string $key,
        public string $level,
        public string $name,
        public string $description,
        public array $permissions,
    ) {}

    public function isGroupLevel(): bool
    {
        return $this->level === self::LEVEL_GROUP;
    }

    public function isGuest(): bool
    {
        return $this->level === self::LEVEL_GUEST;
    }
}
