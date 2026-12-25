<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Modules\Expenses\Services\Claims;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Expense claims (Sprint 43C, ADR-0123). */
final readonly class ExpenseController
{
    public function __construct(private Claims $claims) {}

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'scope' => ['nullable', Rule::in(['mine', 'all'])],
            'status' => ['nullable', Rule::in(['submitted', 'approved', 'declined', 'paid', 'withdrawn'])]]);

        return response()->json($this->claims->list((string) $d['company_id'], (string) ($d['scope'] ?? 'mine'), isset($d['status']) ? (string) $d['status'] : null));
    }

    public function show(string $claim): JsonResponse
    {
        return response()->json(['data' => $this->claims->show($claim)]);
    }

    public function receipt(Request $request): JsonResponse
    {
        $request->validate(['company_id' => ['required', 'uuid'], 'file' => ['required', 'file', 'max:15360']]);
        $file = $request->file('file');

        return response()->json(['data' => $this->claims->receipt((string) $request->input('company_id'), $file instanceof UploadedFile ? $file : throw new \LogicException('No file.'))], 201);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate([
            'company_id' => ['required', 'uuid'], 'kind' => ['nullable', Rule::in(['spend', 'km'])], 'spent_on' => ['required', 'date_format:Y-m-d'],
            'merchant' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', 'string', 'max:20'], 'description' => ['nullable', 'string', 'max:300'],
            'amount_minor' => ['nullable', 'integer', 'min:0', 'max:10000000000'], 'vat_minor' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'km' => ['nullable', 'numeric', 'min:0', 'max:5000'], 'job_id' => ['nullable', 'uuid'], 'receipt' => ['nullable', 'string', 'max:60'],
            'receipt_name' => ['nullable', 'string', 'max:160'], 'no_receipt_reason' => ['nullable', 'string', 'max:200'], 'confirm_duplicate' => ['nullable', 'boolean'],
        ]);

        return response()->json(['data' => $this->claims->create((string) $d['company_id'], $d)], 201);
    }

    public function withdraw(string $claim): JsonResponse
    {
        return response()->json(['data' => $this->claims->withdraw($claim)]);
    }

    public function pay(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['uuid'],
            'paid_on' => ['required', 'date_format:Y-m-d'], 'reference' => ['nullable', 'string', 'max:60']]);

        /** @var list<string> $ids */
        $ids = array_values(array_map('strval', $d['ids']));

        return response()->json(['data' => $this->claims->pay((string) $d['company_id'], $ids, (string) $d['paid_on'], isset($d['reference']) ? (string) $d['reference'] : null)]);
    }

    public function settings(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->claims->settings((string) $d['company_id'])]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'km_rate_minor' => ['sometimes', 'integer', 'min:0', 'max:5000'],
            'receipt_over_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000']]);

        /** @var array{km_rate_minor?: int, receipt_over_minor?: int} $values */
        $values = array_map('intval', array_intersect_key($d, array_flip(['km_rate_minor', 'receipt_over_minor'])));

        return response()->json(['data' => $this->claims->saveSettings((string) $d['company_id'], $values)]);
    }

    public function file(Request $request): StreamedResponse
    {
        $path = $this->claims->receiptPath((string) $request->query('p', ''), (string) $request->attributes->get('uwh.group_id'));

        return $this->claims->disk()->download($path, basename($path), ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=1800']);
    }
}
