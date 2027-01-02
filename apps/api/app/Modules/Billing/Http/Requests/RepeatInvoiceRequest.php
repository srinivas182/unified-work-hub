<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\RecurringInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** "Repeat this invoice": how often, from when, until when, and what to do with each one (ADR-0171). */
final class RepeatInvoiceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'frequency' => ['required', Rule::in(RecurringInvoice::FREQUENCIES)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'max_count' => ['nullable', 'integer', 'min:1', 'max:600'],
            'day_of_month' => ['nullable', 'integer', 'min:1', 'max:31'],
            'mode' => ['required', Rule::in(['issue', 'draft'])],
            'send_email' => ['sometimes', 'boolean'],
            'email_to' => ['nullable', 'email:rfc', 'max:200'],
            'lock_version' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ends_on.after_or_equal' => 'The last date can’t be before the first date.',
            'max_count.max' => 'Choose at most 600 invoices, or no end.',
        ];
    }

    /** @return array{frequency: string, starts_on: string, ends_on: string|null, max_count: int|null, day_of_month: int|null, mode: string, send_email: bool, email_to: string|null, lock_version: int|null} */
    public function payload(): array
    {
        $d = $this->validated();

        return [
            'frequency' => (string) $d['frequency'], 'starts_on' => (string) $d['starts_on'], 'ends_on' => isset($d['ends_on']) ? (string) $d['ends_on'] : null,
            'max_count' => isset($d['max_count']) ? (int) $d['max_count'] : null, 'day_of_month' => isset($d['day_of_month']) ? (int) $d['day_of_month'] : null,
            'mode' => (string) $d['mode'], 'send_email' => (bool) ($d['send_email'] ?? false), 'email_to' => isset($d['email_to']) ? (string) $d['email_to'] : null,
            'lock_version' => isset($d['lock_version']) ? (int) $d['lock_version'] : null,
        ];
    }
}
