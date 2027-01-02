<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Services\BillingSettings;
use App\Modules\Billing\Services\Items;
use App\Support\Money\Vat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A company's billing details and its saved items (Sprint 22A). */
final readonly class BillingSetupController
{
    public function __construct(private BillingSettings $settings, private Items $items) {}

    /**
     * A company's details for quotes and invoices.
     *
     * @response array{data: array<string, mixed>}
     */
    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->settings->show((string) $data['company_id'])]);
    }

    /**
     * Changes a company's details for quotes and invoices. Only the fields given change.
     *
     * @response array{data: array<string, mixed>}
     */
    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'registration_number' => ['sometimes', 'nullable', 'string', 'max:40'],
            'vat_registered' => ['sometimes', 'boolean'],
            'vat_number' => ['sometimes', 'nullable', 'regex:/^4\d{9}$/', Rule::requiredIf(fn (): bool => $request->boolean('vat_registered') && $request->has('vat_number'))],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:160'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'quote_prefix' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9\/-]*$/'],
            'quote_valid_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'quote_terms' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'prices_include_vat' => ['sometimes', 'boolean'],
            'quote_approval_from_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000'],
            'invoice_prefix' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9\/-]*$/'],
            'credit_prefix' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9\/-]*$/'],
            'invoice_due_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'invoice_terms' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'bank_details' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'reminders_on' => ['sometimes', 'boolean'],
            'part_payments_on' => ['sometimes', 'boolean'],
            'part_payment_min_minor' => ['sometimes', 'integer', 'min:100', 'max:100000000'],
            'reminder_days' => ['sometimes', 'array', 'max:6'],
            'reminder_days.*' => ['integer', 'distinct', 'min:-30', 'max:120'],
        ], [
            'vat_number.regex' => 'A South African VAT number has 10 digits and starts with 4.',
            'quote_prefix.regex' => 'Use letters, numbers, - or / only.',
            'invoice_prefix.regex' => 'Use letters, numbers, - or / only.',
            'credit_prefix.regex' => 'Use letters, numbers, - or / only.',
        ]);
        if (isset($data['reminder_days']) && is_array($data['reminder_days'])) {
            $days = array_map('intval', $data['reminder_days']);
            sort($days);
            $data['reminder_days'] = $days;
        }
        $company = (string) $data['company_id'];
        unset($data['company_id']);
        foreach (['legal_name', 'registration_number', 'address', 'phone', 'quote_terms', 'invoice_terms', 'bank_details'] as $key) {
            if (array_key_exists($key, $data) && is_string($data[$key])) {
                $data[$key] = trim(strip_tags($data[$key])) === '' ? null : trim(strip_tags($data[$key]));
            }
        }

        return response()->json(['data' => $this->settings->update($company, $data)]);
    }

    /**
     * A company's saved items, most used first; `q` searches by name.
     *
     * @response array{data: list<array{id: string, company_id: string, name: string, unit: string|null, unit_price_minor: int, vat_code: string, archived: bool, used_count: int}>}
     */
    public function items(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'q' => ['nullable', 'string', 'max:100']]);

        return response()->json(['data' => $this->items->search((string) $data['company_id'], isset($data['q']) ? (string) $data['q'] : null, 50)]);
    }

    /**
     * Saves a product or service with its price.
     *
     * @response 201 array{data: array{id: string, company_id: string, name: string, unit: string|null, unit_price_minor: int, vat_code: string, archived: bool, used_count: int}}
     */
    public function storeItem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'unit' => ['nullable', 'string', 'max:20'],
            'unit_price_minor' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'vat_code' => ['sometimes', Rule::in(Vat::CODES)],
        ]);

        return response()->json(['data' => $this->items->create((string) $data['company_id'], [
            'name' => trim(strip_tags((string) $data['name'])),
            'unit' => isset($data['unit']) && trim((string) $data['unit']) !== '' ? trim((string) $data['unit']) : null,
            'unit_price_minor' => (int) $data['unit_price_minor'],
            'vat_code' => (string) ($data['vat_code'] ?? 'standard'),
        ])], 201);
    }

    /**
     * Changes a saved item, or archives it.
     *
     * @response array{data: array{id: string, company_id: string, name: string, unit: string|null, unit_price_minor: int, vat_code: string, archived: bool, used_count: int}}
     */
    public function updateItem(Request $request, string $item): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:160'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:20'],
            'unit_price_minor' => ['sometimes', 'integer', 'min:0', 'max:10000000000'],
            'vat_code' => ['sometimes', Rule::in(Vat::CODES)],
            'archived' => ['sometimes', 'boolean'],
        ]);
        if (isset($data['name'])) {
            $data['name'] = trim(strip_tags((string) $data['name']));
        }

        /** @var array{name?: string, unit?: string|null, unit_price_minor?: int, vat_code?: string, archived?: bool} $data */
        return response()->json(['data' => $this->items->update($item, $data)]);
    }
}
