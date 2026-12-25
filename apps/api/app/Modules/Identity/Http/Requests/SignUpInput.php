<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Services\PasswordPolicy;
use App\Support\Identifiers\PhoneNumber;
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
            // Sprint 29B: a few sentences about the business, so the hub is built at sign-up.
            'description' => ['sometimes', 'nullable', 'string', 'max:600'],
            // Optional cell number, for tips on WhatsApp once those go out (never shared).
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', new PhoneNumber],
            // Sprint 46A: a partner's referral code from the link they shared.
            'ref' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Za-z0-9-]{4,16}$/'],
        ];
    }
}
