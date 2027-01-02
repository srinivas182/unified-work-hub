<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** "Undo this pay run": why, for the audit trail (ADR-0171). */
final class UndoPayRunRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.required' => 'Say why you’re undoing it.', 'reason.min' => 'Say a little more about why you’re undoing it.'];
    }

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }
}
