<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Confirmed supplier invoices to mark ready to pay; ones over the approval limit go for approval. */
final class MarkReadyRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'invoice_ids' => ['required', 'array', 'min:1', 'max:200'],
            'invoice_ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['invoice_ids.required' => 'Pick at least one invoice.', 'invoice_ids.min' => 'Pick at least one invoice.'];
    }
}
