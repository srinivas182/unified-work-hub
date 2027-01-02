<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Adding or changing a client (in a form request so the API description and My Buddy see every field). */
final class SaveClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // who may add or change clients is checked by the clients service
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'emails' => ['nullable', 'array', 'max:10'],
            'emails.*' => ['string', 'email', 'regex:/@[^@\s]+\.[^@\s.]{2,}$/', 'max:190'],
            'phones' => ['nullable', 'array', 'max:10'],
            'phones.*' => ['string', 'max:30', 'regex:/^[+\d\s()-]{9,30}$/'],
            'home_company_id' => ['nullable', 'uuid'],
            'company_ids' => ['nullable', 'array', 'max:50'],
            'company_ids.*' => ['uuid'],
            'shared' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Fill in the client’s name.',
            'name.min' => 'Use at least 2 letters for the client’s name.',
            'emails.*.email' => '“:input” isn’t an email address. Use one like name@company.co.za.',
            'emails.*.regex' => '“:input” isn’t an email address. Use one like name@company.co.za.',
            'phones.*.regex' => '“:input” isn’t a cell number. Use one like 082 123 4567 or +27 82 123 4567.',
            'phones.*.max' => '“:input” is too long for a cell number.',
            'emails.max' => 'Add at most 10 email addresses.',
            'phones.max' => 'Add at most 10 cell numbers.',
        ];
    }

    /** @return array{name: string, emails: list<string>, phones: list<string>, home_company_id: string|null, company_ids: list<string>, shared?: bool} */
    public function toData(): array
    {
        $data = $this->validated();

        return [
            'name' => (string) $data['name'],
            'emails' => array_values((array) ($data['emails'] ?? [])),
            'phones' => array_values((array) ($data['phones'] ?? [])),
            'home_company_id' => isset($data['home_company_id']) ? (string) $data['home_company_id'] : null,
            'company_ids' => array_values(array_map(strval(...), (array) ($data['company_ids'] ?? []))),
        ] + (array_key_exists('shared', $data) ? ['shared' => (bool) $data['shared']] : []);
    }
}
