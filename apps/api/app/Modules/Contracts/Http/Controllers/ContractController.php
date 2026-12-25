<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Http\Controllers;

use App\Modules\Contracts\Services\Contracts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Contracts and renewal alerts (Sprint 43B, ADR-0122). */
final readonly class ContractController
{
    public function __construct(private Contracts $contracts) {}

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'kind' => ['nullable', Rule::in(['client', 'supplier', 'other'])]]);
        $list = $this->contracts->list((string) $d['company_id'], $d['kind'] ?? null);

        return response()->json(['data' => $list['contracts'], 'summary' => $list['summary']]);
    }

    public function show(string $contract): JsonResponse
    {
        return response()->json(['data' => $this->contracts->show($contract)]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], ...$this->rules(true)]);

        return response()->json(['data' => $this->contracts->create((string) $d['company_id'], $d)], 201);
    }

    public function update(Request $request, string $contract): JsonResponse
    {
        return response()->json(['data' => $this->contracts->update($contract, $request->validate($this->rules(false)))]);
    }

    public function renew(Request $request, string $contract): JsonResponse
    {
        $d = $request->validate(['until' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->contracts->renew($contract, $d['until'] ?? null)]);
    }

    public function end(string $contract): JsonResponse
    {
        return response()->json(['data' => $this->contracts->endAt($contract)]);
    }

    public function attach(Request $request, string $contract): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:20480']]);
        $file = $request->file('file');

        return response()->json(['data' => $this->contracts->attach($contract, $file instanceof UploadedFile ? $file : throw new \LogicException('No file.'))]);
    }

    public function file(Request $request): StreamedResponse
    {
        $path = (string) $request->query('p', '');
        $group = (string) $request->attributes->get('uwh.group_id');
        abort_unless($group !== '' && str_starts_with($path, $group.'/') && ! str_contains($path, '..') && $this->contracts->disk()->exists($path), 404);

        return $this->contracts->disk()->download($path, basename($path), ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=1800']);
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'title' => [$req, 'string', 'min:2', 'max:160'], 'party_kind' => [$req, Rule::in(['client', 'supplier', 'other'])], 'client_id' => ['sometimes', 'nullable', 'uuid'],
            'party_name' => [$req, 'string', 'min:2', 'max:160'], 'reference' => ['sometimes', 'nullable', 'string', 'max:60'], 'starts_on' => [$req, 'date_format:Y-m-d'],
            'ends_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'notice_days' => ['sometimes', 'integer', 'min:0', 'max:730'], 'alert_days' => ['sometimes', 'integer', Rule::in(Contracts::ALERT_CHOICES)],
            'renewal' => ['sometimes', Rule::in(['auto', 'manual', 'none'])], 'renew_months' => ['sometimes', 'integer', 'min:1', 'max:120'],
            'value_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000'], 'value_period' => ['sometimes', Rule::in(['once', 'month', 'year'])],
            'owner_id' => ['sometimes', 'nullable', 'uuid'], 'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ];
    }
}
