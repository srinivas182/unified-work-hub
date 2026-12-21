<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use Illuminate\Validation\Rules\Password;

/**
 * Password rules (OWASP ASVS V2.1): long passphrases welcome, no composition
 * rules, and nothing that appears in known data breaches (checked through
 * Have I Been Pwned's range API: only the first 5 characters of a SHA-1 hash
 * leave the server).
 */
final class PasswordPolicy
{
    /** @return list<mixed> */
    public static function rules(): array
    {
        return [
            'required',
            'string',
            'max:128',
            Password::min((int) config('uwh.identity.password_min_length', 12))->uncompromised(),
        ];
    }
}
