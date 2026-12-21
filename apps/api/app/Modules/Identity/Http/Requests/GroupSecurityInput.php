<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class GroupSecurityInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'require_two_factor' => ['required', 'boolean'],
            'two_factor_grace_days' => ['sometimes', 'integer', 'min:0', 'max:30'],
        ];
    }
}
