<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

use App\Modules\Identity\Models\User;

/** Result of a correct password: what still stands between the person and their workspace. */
final readonly class SignInOutcome
{
    public const SIGNED_IN = 'signed_in';

    public const TWO_FACTOR_REQUIRED = 'two_factor_required';

    public const TWO_FACTOR_SETUP_REQUIRED = 'two_factor_setup_required';

    public function __construct(public User $user, public string $status) {}
}
