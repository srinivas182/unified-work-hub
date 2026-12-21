<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Support\Identifiers\Identifier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Invite by email address or by cell number (exactly one). */
final class InviteInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_id' => ['required', 'uuid'],
            'email' => ['required_without:phone', 'prohibits:phone', 'nullable', 'string', 'email:rfc', 'max:254'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:20'],
            // System role key, or "custom" with role_id. Who may give what is checked by RoleAssignment.
            'role' => ['required', 'string', 'max:40'],
            'role_id' => ['required_if:role,custom', 'nullable', 'uuid'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $phone = $this->input('phone');
            if (is_string($phone) && Identifier::normalisePhone($phone) === null) {
                $validator->errors()->add('phone', 'Enter a valid cell number, like 082 123 4567.');
            }
        }];
    }

    public function normalisedEmail(): ?string
    {
        $email = $this->input('email');

        return is_string($email) ? mb_strtolower(trim($email)) : null;
    }

    public function normalisedPhone(): ?string
    {
        $phone = $this->input('phone');

        return is_string($phone) ? Identifier::normalisePhone($phone) : null;
    }
}
