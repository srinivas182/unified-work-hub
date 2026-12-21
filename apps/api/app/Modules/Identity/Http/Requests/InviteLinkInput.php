<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class InviteLinkInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_id' => ['required', 'uuid'],
            'role' => ['required', 'string', 'max:40'],
            'role_id' => ['required_if:role,custom', 'nullable', 'uuid'],
            'expires_in_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'max_uses' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'auto_approve' => ['sometimes', 'boolean'],
            'allowed_domain' => ['sometimes', 'nullable', 'string', 'max:190', 'regex:/^(?=.{3,190}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['allowed_domain.regex' => 'Enter a domain like ekasi.co.za, without the @.'];
    }

    public function allowedDomain(): ?string
    {
        $value = $this->input('allowed_domain');

        return is_string($value) && trim($value) !== '' ? mb_strtolower(trim($value)) : null;
    }
}
