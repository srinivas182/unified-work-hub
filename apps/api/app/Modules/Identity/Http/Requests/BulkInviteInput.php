<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Up to 100 people with the same company and role. Each row is an email
 * address or a cell number; each row succeeds or fails on its own.
 */
final class BulkInviteInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_id' => ['required', 'uuid'],
            'role' => ['required', 'string', 'max:40'],
            'role_id' => ['required_if:role,custom', 'nullable', 'uuid'],
            'people' => ['required', 'array', 'min:1', 'max:100'],
            'people.*' => ['required', 'string', 'max:254'],
        ];
    }

    /** @return list<string> */
    public function people(): array
    {
        $rows = $this->input('people', []);

        return is_array($rows) ? array_values(array_map(static fn (mixed $r): string => trim((string) $r), array_filter($rows, is_string(...)))) : [];
    }
}
