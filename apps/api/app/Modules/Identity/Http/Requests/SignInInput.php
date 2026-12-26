<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SignInInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:128'],
            'human_check' => ['nullable', 'string', 'max:2048'],
            // Mobile only: a name the person will recognise under "Your devices", and the app's device id.
            'device_name' => [$this->routeIs('api.v1.auth.mobile.*') ? 'required' : 'prohibited', 'string', 'max:100'],
            'device_id' => [$this->routeIs('api.v1.auth.mobile.*') ? 'required' : 'prohibited', 'string', 'min:32', 'max:100'],
        ];
    }
}
