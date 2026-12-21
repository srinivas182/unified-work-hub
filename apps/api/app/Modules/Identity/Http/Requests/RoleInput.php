<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A custom role: a name, a built-in role to start from, and its permissions. */
final class RoleInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'description' => ['nullable', 'string', 'max:200'],
            'base' => [$creating ? 'required' : 'prohibited', 'string', 'max:40'],
            'company_id' => [$creating ? 'nullable' : 'prohibited', 'uuid'],
            'permissions' => ['present', 'array', 'max:500'],
            'permissions.*' => ['string', 'max:120', 'distinct'],
        ];
    }

    /** @return list<string> */
    public function permissions(): array
    {
        $value = $this->input('permissions', []);

        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    public function cleanName(): string
    {
        return trim(strip_tags($this->string('name')->value()));
    }

    public function cleanDescription(): ?string
    {
        $value = $this->input('description');

        return is_string($value) && trim($value) !== '' ? trim(strip_tags($value)) : null;
    }
}
