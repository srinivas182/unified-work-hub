<?php

declare(strict_types=1);

namespace App\Modules\Property\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A lease on a unit (Sprint 28A); the service checks dates and who may change it. */
final class LeaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'tenant_name' => ['required', 'string', 'max:120'],
            'tenant_phone' => ['nullable', 'string', 'max:20'],
            'tenant_email' => ['nullable', 'string', 'max:190'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date'],
            'rent_minor' => ['required', 'integer', 'min:1', 'max:100000000'],
            'deposit_minor' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'escalation_bp' => ['nullable', 'integer', 'min:0', 'max:5000'],
        ];
    }
}
