<?php

declare(strict_types=1);

namespace App\Modules\Audit\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class AuditSettingsInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'retention_days' => ['required', 'integer',
                'min:'.(int) config('uwh.audit.min_retention_days', 90),
                'max:'.(int) config('uwh.audit.max_retention_days', 2555)],
        ];
    }
}
