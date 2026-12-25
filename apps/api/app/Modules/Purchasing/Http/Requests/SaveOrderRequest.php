<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Requests;

use App\Support\Money\Vat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Changing a draft purchase order. Lines, when given, replace the lines there. */
final class SaveOrderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'lock_version' => ['sometimes', 'integer', 'min:1'],
            'supplier_id' => ['sometimes', 'nullable', 'uuid'],
            'supplier' => ['sometimes', 'array'],
            'supplier.name' => ['nullable', 'string', 'max:160'],
            'supplier.email' => ['nullable', 'email:rfc', 'max:254'],
            'supplier.phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]{6,30}$/'],
            'supplier.address' => ['nullable', 'string', 'max:500'],
            'supplier.vat_number' => ['nullable', 'regex:/^4\d{9}$/'],
            'title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'deliver_to' => ['sometimes', 'nullable', 'string', 'max:500'],
            'expected_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'terms' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'job_id' => ['sometimes', 'nullable', 'uuid'],
            'prices_include_vat' => ['sometimes', 'boolean'],
            'lines' => ['sometimes', 'array', 'max:200'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.quantity_milli' => ['required', 'integer', 'min:1', 'max:100000000'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price_minor' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'lines.*.vat_code' => ['sometimes', Rule::in(Vat::CODES)],
            'lines.*.stock_item_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
