<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Declining a deletion needs a reason the person will read (Sprint 31D). */
final class DeclineDataRequestInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:1000']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.required' => 'Say why, in words the person will understand. They will read this.', 'reason.min' => 'Say a little more; the person will read this.'];
    }
}
