<?php

declare(strict_types=1);

namespace App\Modules\Property\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A unit and its owner (Sprint 28A); the service checks who may change it. */
final class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'company_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'uuid'],
            'building' => ['nullable', 'string', 'max:120'],
            'label' => ['required', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:240'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'owner_phone' => ['nullable', 'string', 'max:20'],
            'owner_email' => ['nullable', 'string', 'max:190'],
            'approval_limit_minor' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }
}
