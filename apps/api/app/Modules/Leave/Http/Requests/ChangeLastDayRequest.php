<?php

declare(strict_types=1);

namespace App\Modules\Leave\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A new last day for approved leave. Who may change it is checked in LeaveRequests. */
final class ChangeLastDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['to' => ['required', 'date_format:Y-m-d'], 'end_half' => ['sometimes', 'boolean']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['to.required' => 'Choose the new last day.', 'to.date_format' => 'Choose the new last day.'];
    }
}
