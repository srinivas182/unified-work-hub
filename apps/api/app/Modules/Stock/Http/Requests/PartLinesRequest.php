<?php

declare(strict_types=1);

namespace App\Modules\Stock\Http\Requests;

use App\Modules\Stock\Http\Controllers\StockController;
use Illuminate\Foundation\Http\FormRequest;

/** Parts used on (or returned from) a job: which items, how many, and from where. */
final class PartLinesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // checked by the parts service
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'location_id' => ['nullable', 'uuid'],
            'client_ref' => ['nullable', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.item_id' => ['required', 'uuid'],
            'lines.*.quantity_milli' => StockController::QTY,
        ];
    }

    /** @return array{0: string|null, 1: list<array{item_id: string, quantity_milli: int}>, 2: string|null} */
    public function toParts(): array
    {
        $data = $this->validated();

        return [isset($data['location_id']) ? (string) $data['location_id'] : null,
            array_map(static fn (array $l): array => ['item_id' => (string) $l['item_id'], 'quantity_milli' => (int) $l['quantity_milli']], array_values((array) $data['lines'])),
            isset($data['client_ref']) ? (string) $data['client_ref'] : null];
    }
}
