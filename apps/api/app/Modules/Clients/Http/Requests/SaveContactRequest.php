<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Adding or changing a person at a client. */
final class SaveContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // checked by the client profile service
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'role' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[+\d\s()-]{9,30}$/'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array{name: string, role: string|null, email: string|null, phone: string|null, is_primary: bool} */
    public function toData(): array
    {
        $data = $this->validated();

        return [
            'name' => trim((string) $data['name']),
            'role' => isset($data['role']) ? trim((string) $data['role']) : null,
            'email' => isset($data['email']) ? (string) $data['email'] : null,
            'phone' => isset($data['phone']) ? (string) $data['phone'] : null,
            'is_primary' => (bool) ($data['is_primary'] ?? false),
        ];
    }
}
