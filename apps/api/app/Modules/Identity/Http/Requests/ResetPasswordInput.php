<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Services\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class ResetPasswordInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => PasswordPolicy::rules(),
        ];
    }
}
