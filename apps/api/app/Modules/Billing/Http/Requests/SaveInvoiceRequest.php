<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

/** Saving a draft invoice or credit note: as a quote, with a due date (and a reason on credit notes), and no optional lines. */
final class SaveInvoiceRequest extends SaveQuoteRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['valid_until'], $rules['lines.*.optional']);

        return $rules + [
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
            'credit_reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + ['due_on.after_or_equal' => 'The due date can’t be before the invoice’s date.'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = parent::payload();
        if (isset($data['credit_reason']) && is_string($data['credit_reason'])) {
            $data['credit_reason'] = trim(strip_tags($data['credit_reason'])) ?: null;
        }

        return $data;
    }
}
