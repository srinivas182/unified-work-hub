<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A collection or delivery (Sprint 28B); the service checks who may change it. */
final class StopRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'kind' => [$creating ? 'required' : 'prohibited', 'in:collect,deliver'],
            'address' => [$creating ? 'required' : 'sometimes', 'string', 'max:240'],
            'place' => ['nullable', 'string', 'max:120'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
            'window_from' => ['nullable', 'string', 'max:30'],
            'window_to' => ['nullable', 'string', 'max:30'],
            'run_date' => ['nullable', 'date'],
            'driver_id' => ['nullable', 'uuid'],
        ];
    }
}
