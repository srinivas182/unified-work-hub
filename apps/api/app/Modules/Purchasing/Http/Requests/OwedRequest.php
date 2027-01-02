<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Which company's debts to suppliers to show (what we owe each supplier, by how late). */
final class OwedRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['company_id' => ['sometimes', 'nullable', 'uuid']];
    }
}
