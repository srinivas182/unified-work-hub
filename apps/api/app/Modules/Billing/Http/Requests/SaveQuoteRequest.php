<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Support\Money\Vat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Saving a draft quote: its details and all its lines. Every field is optional; lines, when given, replace the lines there. */
class SaveQuoteRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'lock_version' => ['sometimes', 'integer', 'min:1'],
            'client_id' => ['sometimes', 'nullable', 'uuid'],
            'bill_to' => ['sometimes', 'array'],
            'bill_to.name' => ['nullable', 'string', 'max:160'],
            'bill_to.email' => ['nullable', 'email:rfc', 'max:160'],
            'bill_to.phone' => ['nullable', 'string', 'max:30'],
            'bill_to.address' => ['nullable', 'string', 'max:500'],
            'bill_to.vat_number' => ['nullable', 'regex:/^4\d{9}$/'],
            'bill_to.reference' => ['nullable', 'string', 'max:60'],
            'title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'issued_on' => ['sometimes', 'date_format:Y-m-d'],
            'valid_until' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
            'prices_include_vat' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'terms' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'lines' => ['sometimes', 'array', 'max:200'],
            'lines.*.kind' => ['required', Rule::in(['item', 'heading'])],
            'lines.*.description' => ['present', 'nullable', 'string', 'max:2000'],
            'lines.*.item_id' => ['nullable', 'uuid'],
            'lines.*.quantity_milli' => ['required_if:lines.*.kind,item', 'integer', 'min:0', 'max:100000000'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.unit_price_minor' => ['required_if:lines.*.kind,item', 'integer', 'min:0', 'max:10000000000'],
            'lines.*.discount_bp' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'lines.*.vat_code' => ['sometimes', Rule::in(Vat::CODES)],
            'lines.*.optional' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'bill_to.vat_number.regex' => 'A South African VAT number has 10 digits and starts with 4.',
            'valid_until.after_or_equal' => '“Valid until” can’t be before the quote’s date.',
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();
        foreach (['title', 'notes', 'terms'] as $key) {
            if (array_key_exists($key, $data) && is_string($data[$key])) {
                $data[$key] = trim(strip_tags($data[$key])) === '' ? null : trim(strip_tags($data[$key]));
            }
        }
        if (isset($data['lines']) && is_array($data['lines'])) {
            foreach ($data['lines'] as $i => $line) {
                $data['lines'][$i]['description'] = trim(strip_tags((string) ($line['description'] ?? '')));
            }
        }

        return $data;
    }
}
