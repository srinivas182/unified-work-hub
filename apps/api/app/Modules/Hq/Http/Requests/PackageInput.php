<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PackageInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'key' => [$creating ? 'required' : 'prohibited', 'string', 'max:60', 'regex:/^[a-z][a-z0-9-]*$/'],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'modules' => ['present', 'array', 'max:100'],
            'modules.*' => ['string', 'max:60', 'distinct'],
            'features' => ['present', 'array', 'max:100'],
            'features.*' => ['string', 'max:60', 'distinct'],
            'price_per_seat_minor' => ['required', 'integer', 'min:0', 'max:100000000'],
            'currency' => ['required', 'string', 'in:ZAR,USD,EUR,KES,NGN,BWP,NAD'],
            'min_seats' => ['required', 'integer', 'min:1', 'max:10000'],
        ];
    }

    /** @return array{name: string, description: string|null, modules: list<string>, features: list<string>, price_per_seat_minor: int, currency: string, min_seats: int} */
    public function contents(): array
    {
        /** @var list<string> $modules */
        $modules = array_values(array_filter((array) $this->input('modules', []), is_string(...)));
        /** @var list<string> $features */
        $features = array_values(array_filter((array) $this->input('features', []), is_string(...)));
        $description = $this->input('description');

        return [
            'name' => trim(strip_tags($this->string('name')->value())),
            'description' => is_string($description) && trim($description) !== '' ? trim(strip_tags($description)) : null,
            'modules' => $modules,
            'features' => $features,
            'price_per_seat_minor' => $this->integer('price_per_seat_minor'),
            'currency' => $this->string('currency')->value(),
            'min_seats' => $this->integer('min_seats'),
        ];
    }
}
