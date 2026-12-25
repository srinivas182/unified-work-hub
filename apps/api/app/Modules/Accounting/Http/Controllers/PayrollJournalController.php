<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Services\PayrollJournals\PayrollJournals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Payroll run elsewhere, into the books (Sprint 38D, ADR-0108). */
final readonly class PayrollJournalController
{
    public function __construct(private PayrollJournals $journals) {}

    public function status(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->journals->status($this->company($request))]);
    }

    public function choose(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'client_id' => ['required', 'string', 'max:40']]);
        $this->journals->choose((string) $data['company_id'], (string) $data['client_id']);

        return response()->json(['data' => $this->journals->status((string) $data['company_id'])]);
    }

    public function preview(Request $request, string $run): JsonResponse
    {
        return response()->json(['data' => $this->journals->preview($this->company($request), $run)]);
    }

    public function import(Request $request, string $run): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'mappings' => ['sometimes', 'array', 'max:80'], 'mappings.*' => ['uuid']]);
        $entry = $this->journals->import((string) $data['company_id'], $run, self::mappings($data));

        return response()->json(['data' => ['entry_id' => $entry->id, 'number' => $entry->number]], 201);
    }

    public function previewFile(Request $request): JsonResponse
    {
        $data = $this->fileData($request);

        return response()->json(['data' => $this->journals->previewFile((string) $data['company_id'], (string) $data['csv'], (string) $data['date'], (string) $data['memo'])]);
    }

    public function importFile(Request $request): JsonResponse
    {
        $data = $this->fileData($request) + $request->validate(['mappings' => ['sometimes', 'array', 'max:80'], 'mappings.*' => ['uuid']]);
        $entry = $this->journals->importFile((string) $data['company_id'], (string) $data['csv'], (string) $data['date'], (string) $data['memo'], self::mappings($data));

        return response()->json(['data' => ['entry_id' => $entry->id, 'number' => $entry->number]], 201);
    }

    /** @return array<string, mixed> */
    private function fileData(Request $request): array
    {
        return $request->validate(['company_id' => ['required', 'uuid'], 'csv' => ['required', 'string', 'max:500000'], 'date' => ['required', 'date_format:Y-m-d'],
            'memo' => ['required', 'string', 'max:200']]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private static function mappings(array $data): array
    {
        $out = [];
        foreach ((array) ($data['mappings'] ?? []) as $label => $account) {
            $out[(string) $label] = (string) $account;
        }

        return $out;
    }

    private function company(Request $request): string
    {
        return (string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'];
    }
}
