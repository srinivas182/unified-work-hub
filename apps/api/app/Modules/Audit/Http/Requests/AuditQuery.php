<?php

declare(strict_types=1);

namespace App\Modules\Audit\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Filters for the audit log. */
final class AuditQuery extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_id' => ['sometimes', 'uuid'],
            'actor_id' => ['sometimes', 'uuid'],
            'subject_id' => ['sometimes', 'uuid'],
            'action' => ['sometimes', 'string', 'max:80', 'regex:/^[a-z0-9._-]+$/'],
            'area' => ['sometimes', 'in:finance'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'cursor' => ['sometimes', 'string', 'max:500'],
        ];
    }
}
