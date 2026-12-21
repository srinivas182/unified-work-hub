<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PersonRoleInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', 'max:40'],
            'role_id' => ['required_if:role,custom', 'nullable', 'uuid'],
        ];
    }
}
