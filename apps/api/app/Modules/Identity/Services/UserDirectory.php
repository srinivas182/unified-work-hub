<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use App\Support\Identifiers\Identifier;
use Illuminate\Support\Facades\DB;

/** Finds people in this cell by email address or cell number. */
final class UserDirectory
{
    public function find(Identifier $identifier): ?User
    {
        return $identifier->type === 'email'
            ? User::query()->where(DB::raw('lower(email)'), $identifier->value)->first()
            : User::query()->where('phone', $identifier->value)->first();
    }

    public function emailTaken(string $email): bool
    {
        return User::query()->where(DB::raw('lower(email)'), mb_strtolower($email))->exists();
    }

    public function phoneTaken(string $phone): bool
    {
        return User::query()->where('phone', $phone)->exists();
    }
}
