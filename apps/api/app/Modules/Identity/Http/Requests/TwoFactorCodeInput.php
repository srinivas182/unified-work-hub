<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A 6-digit code from the authenticator app, or a recovery code (XXXXX-XXXXX). */
final class TwoFactorCodeInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20'],
            'challenge_token' => [$this->routeIs('api.v1.auth.mobile.*') ? 'required' : 'prohibited', 'string', 'max:2000'],
            'device_name' => [$this->routeIs('api.v1.auth.mobile.*') ? 'required' : 'prohibited', 'string', 'max:100'],
            'device_id' => [$this->routeIs('api.v1.auth.mobile.*') ? 'required' : 'prohibited', 'string', 'min:32', 'max:100'],
        ];
    }
}
