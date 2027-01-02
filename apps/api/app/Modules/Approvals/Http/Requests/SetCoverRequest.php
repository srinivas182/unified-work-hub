<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** "While I'm away, send my approvals to…": who, and from which day to which day (ADR-0171). */
final class SetCoverRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'cover_user_id' => ['required', 'uuid'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:300'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['cover_user_id.required' => 'Choose who decides while you’re away.', 'ends_on.after_or_equal' => 'The last day can’t be before the first day.'];
    }

    /** @return array{cover_user_id: string, starts_on: string, ends_on: string, note: string|null} */
    public function payload(): array
    {
        $d = $this->validated();

        return ['cover_user_id' => (string) $d['cover_user_id'], 'starts_on' => (string) $d['starts_on'], 'ends_on' => (string) $d['ends_on'], 'note' => isset($d['note']) ? (string) $d['note'] : null];
    }
}
