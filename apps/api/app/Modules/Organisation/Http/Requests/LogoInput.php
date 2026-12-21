<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class LogoInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'file', 'max:'.(int) config('uwh.branding.logo_max_kb', 2048), 'mimetypes:image/png,image/jpeg,image/webp'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'logo.mimetypes' => 'Upload a PNG, JPEG or WebP image.',
            'logo.max' => 'That file is too big. Use one under 2 MB.',
        ];
    }
}
