<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class BrandingInput extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'brand_color' => ['present', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            /**
             * Renamed terms, keyed by term (see `wording_terms` on GET /companies).
             *
             * @var array<string, string|null>
             */
            'wording' => ['present', 'array'],
            'wording.*' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function ($validator): void {
            $known = array_keys((array) config('uwh.wording_terms'));
            foreach (array_keys((array) $this->input('wording', [])) as $key) {
                if (! in_array($key, $known, true)) {
                    $validator->errors()->add('wording', 'Only the listed terms can be renamed.');
                }
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['brand_color.regex' => 'Use a colour like #2563EB.'];
    }

    /** @return array<string, string> */
    public function wording(): array
    {
        $wording = [];
        foreach ((array) $this->input('wording', []) as $key => $value) {
            if (is_string($key)) {
                $wording[$key] = is_string($value) ? $value : '';
            }
        }

        return $wording;
    }

    public function brandColor(): ?string
    {
        $color = $this->input('brand_color');

        return is_string($color) ? $color : null;
    }
}
