<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The bank paid: the date, the bank's reference, and (for a batch) any invoices it didn't pay. */
final class MarkPaidRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:60'],
            'not_paid_invoice_ids' => ['sometimes', 'array', 'max:500'],
            'not_paid_invoice_ids.*' => ['uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['paid_on.required' => 'Say which day the bank paid it.', 'paid_on.date_format' => 'Pick the day the bank paid it.'];
    }
}
