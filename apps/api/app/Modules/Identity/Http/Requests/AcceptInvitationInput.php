<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Services\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

/** A new person accepting an invitation creates their account. */
final class AcceptInvitationInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'password' => PasswordPolicy::rules(),
            // Only used for cell-number invitations: an email address is optional.
            'email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:254'],
        ];
    }
}
