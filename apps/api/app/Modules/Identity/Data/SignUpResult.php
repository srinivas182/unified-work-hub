<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

use App\Modules\Identity\Models\User;
use App\Modules\Organisation\Data\GroupSummary;

final readonly class SignUpResult
{
    public function __construct(
        public User $user,
        public GroupSummary $group,
        public string $handoffCode,
    ) {}
}
