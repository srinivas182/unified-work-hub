<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Either the link's token, or the email address and the 6-digit code. */
final class ConfirmSignUpInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['required_without:code', 'nullable', 'string', 'max:100'],
            'email' => ['required_with:code', 'nullable', 'string', 'email:rfc', 'max:254'],
            'code' => ['required_without:token', 'nullable', 'string', 'digits:6'],
            'client' => ['sometimes', 'in:web,mobile'],
            'device_name' => ['required_if:client,mobile', 'nullable', 'string', 'max:100'],
        ];
    }
}
