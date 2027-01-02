<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** "Ask for a deposit" on an accepted quote: a percentage of the quote, or an amount with VAT included (ADR-0171). */
final class AskDepositRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'percent' => ['nullable', 'required_without:amount_minor', 'prohibits:amount_minor', 'numeric', 'min:0.01', 'max:100'],
            'amount_minor' => ['nullable', 'required_without:percent', 'integer', 'min:1', 'max:10000000000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'percent.required_without' => 'Give a percentage or an amount.',
            'amount_minor.required_without' => 'Give a percentage or an amount.',
            'percent.prohibits' => 'Give a percentage or an amount, not both.',
            'percent.max' => 'A deposit can’t be more than 100%.',
        ];
    }

    /** The percentage in basis points (50% = 5000), or null when an amount was given. */
    public function percentBp(): ?int
    {
        $p = $this->validated('percent');

        return $p === null ? null : (int) round((float) $p * 100);
    }

    public function amountMinor(): ?int
    {
        $a = $this->validated('amount_minor');

        return $a === null ? null : (int) $a;
    }
}
