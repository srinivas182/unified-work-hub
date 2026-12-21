<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Sensitive changes ask for the current password again. */
final class PasswordConfirmationInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:128', 'current_password:sanctum']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['password.current_password' => 'That password isn’t right.'];
    }
}
