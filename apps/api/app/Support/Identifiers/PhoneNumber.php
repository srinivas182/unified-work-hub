<?php

declare(strict_types=1);

namespace App\Support\Identifiers;

use Illuminate\Contracts\Validation\ValidationRule;

/** A cell number we can read: South African, or international with a +. */
final class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, \Closure $fail): void
    {
        if (is_string($value) && $value !== '' && Identifier::normalisePhone($value) === null) {
            $fail('Enter a cell number like 082 123 4567 or +27 82 123 4567.');
        }
    }
}
