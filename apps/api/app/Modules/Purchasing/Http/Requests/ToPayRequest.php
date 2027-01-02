<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Which company's supplier invoices to pay, and whether to include ones paid in the last 90 days. */
final class ToPayRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_id' => ['sometimes', 'nullable', 'uuid'],
            'show' => ['sometimes', 'nullable', 'in:paid'],
        ];
    }
}
