<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Requests;

use App\Support\Money\Vat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Asking to buy something, or changing the request. Lines, when given, replace the lines there. */
final class SavePurchaseRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'lock_version' => ['sometimes', 'integer', 'min:1'],
            'title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'needed_by' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'supplier_id' => ['sometimes', 'nullable', 'uuid'],
            'supplier_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'supplier_email' => ['sometimes', 'nullable', 'email:rfc', 'max:254'],
            'supplier_phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[0-9+() -]{6,30}$/'],
            'job_id' => ['sometimes', 'nullable', 'uuid'],
            'prices_include_vat' => ['sometimes', 'boolean'],
            'lines' => ['sometimes', 'array', 'max:50'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.quantity_milli' => ['required', 'integer', 'min:1', 'max:100000000'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price_minor' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'lines.*.vat_code' => ['sometimes', Rule::in(Vat::CODES)],
            'lines.*.stock_item_id' => ['sometimes', 'nullable', 'uuid'],
            'photo_ids' => ['sometimes', 'array', 'max:8'],
            'photo_ids.*' => ['uuid'],
        ];
    }
}
