<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Services\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class SignUpInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => PasswordPolicy::rules(),
            'company_name' => ['required', 'string', 'min:2', 'max:120'],
        ];
    }
}
