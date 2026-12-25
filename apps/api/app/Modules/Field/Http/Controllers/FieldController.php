<?php

declare(strict_types=1);

namespace App\Modules\Field\Http\Controllers;

use App\Modules\Field\Services\Board;
use App\Modules\Field\Services\Cards;
use App\Modules\Field\Services\FieldAccess;
use App\Modules\Field\Services\Reports;
use App\Modules\Field\Services\Visits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Field service: visits on jobs, the dispatch board and my visits (Sprint 42, ADR-0118). */
final readonly class FieldController
{
    public function __construct(private Visits $visits, private Board $board, private Cards $cards, private Reports $reports, private FieldAccess $access) {}

    public function forJob(string $job): JsonResponse
    {
        return response()->json(['data' => $this->visits->forJob($job)]);
    }

    public function add(Request $request, string $job): JsonResponse
    {
        return response()->json(['data' => $this->visits->add($job, $request->validate($this->rules(true)))], 201);
    }

    public function update(Request $request, string $visit): JsonResponse
    {
        return response()->json(['data' => $this->visits->update($visit, $request->validate($this->rules(false)))]);
    }

    public function remove(string $visit): Response
    {
        $this->visits->remove($visit);

        return response()->noContent();
    }

    public function step(Request $request, string $visit): JsonResponse
    {
        $d = $request->validate(['step' => ['required', Rule::in(['on_the_way', 'arrived', 'done', 'not_done'])], 'outcome' => ['nullable', 'string', 'max:500'],
            'at' => ['nullable', 'date']]);

        return response()->json(['data' => $this->visits->step($visit, (string) $d['step'], $d['outcome'] ?? null, isset($d['at']) ? (string) $d['at'] : null)]);
    }

    public function board(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'date' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->board->day((string) $d['company_id'], (string) ($d['date'] ?? self::today()))]);
    }

    public function routeOrder(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'technician_id' => ['required', 'uuid'], 'date' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->board->routeOrder((string) $d['company_id'], (string) $d['technician_id'], (string) $d['date'])]);
    }

    public function mine(Request $request): JsonResponse
    {
        $d = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->visits->mine((string) ($d['date'] ?? self::today()))]);
    }

    public function cards(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->cards->list((string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'])]);
    }

    public function saveCard(Request $request, ?string $card = null): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'job_type_key' => ['nullable', 'string', 'max:60'],
            'signature' => ['required', Rule::in(Cards::SIGNATURE)], 'fields' => ['required', 'array', 'min:1', 'max:30'], 'fields.*.label' => ['required', 'string', 'max:120'],
            'fields.*.type' => ['required', Rule::in(Cards::TYPES)], 'fields.*.key' => ['nullable', 'string', 'max:40'], 'fields.*.required' => ['sometimes', 'boolean'],
            'fields.*.options' => ['sometimes', 'array', 'max:12'], 'fields.*.options.*' => ['string', 'max:80']]);
        /** @var list<array<string, mixed>> $fields */
        $fields = array_values($d['fields']);

        return response()->json(['data' => $this->cards->save((string) $d['company_id'], $card, ['name' => (string) $d['name'], 'job_type_key' => $d['job_type_key'] ?? null,
            'signature' => (string) $d['signature'], 'fields' => $fields])], $card === null ? 201 : 200);
    }

    public function deleteCard(Request $request, string $card): Response
    {
        $this->cards->delete((string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'], $card);

        return response()->noContent();
    }

    public function card(string $visit): JsonResponse
    {
        return response()->json(['data' => $this->reports->forVisit($visit)]);
    }

    public function report(Request $request, string $visit): JsonResponse
    {
        $d = $request->validate(['answers' => ['nullable'], 'photos' => ['sometimes', 'array', 'max:20'], 'photos.*' => ['file', 'max:10240'], 'photo_fields' => ['sometimes', 'array'],
            'photo_fields.*' => ['string', 'max:40'], 'signature' => ['nullable', 'string', 'max:20000'], 'signed_by' => ['nullable', 'string', 'max:120'], 'client_ref' => ['nullable', 'uuid']]);
        $answers = is_string($d['answers'] ?? null) ? json_decode((string) $d['answers'], true) : ($d['answers'] ?? []);
        $photos = array_values(array_filter((array) $request->file('photos', []), fn ($f): bool => $f instanceof UploadedFile));
        /** @var list<string> $fields */
        $fields = array_values(array_map('strval', (array) ($d['photo_fields'] ?? [])));

        return response()->json(['data' => $this->reports->submit($visit, is_array($answers) ? $answers : [], $photos, $fields, $d['signature'] ?? null, $d['signed_by'] ?? null,
            $d['client_ref'] ?? null)], 201);
    }

    public function reportPdf(string $visit): Response
    {
        $v = $this->access->visit($visit);

        return response($this->reports->pdf($v), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="service-report.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function sharedReport(string $visit): Response
    {
        return response($this->reports->sharedPdf($visit), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="service-report.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    public function photo(Request $request): StreamedResponse
    {
        $path = (string) $request->query('p', '');
        $group = (string) $request->attributes->get('uwh.group_id');
        abort_unless($group !== '' && str_starts_with($path, $group.'/') && ! str_contains($path, '..') && $this->reports->disk()->exists($path), 404);

        return $this->reports->disk()->download($path, basename($path), ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=1800']);
    }

    private static function today(): string
    {
        return Carbon::now(Visits::TZ)->toDateString();
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $adding): array
    {
        return [
            'technician_id' => ['sometimes', 'nullable', 'uuid'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'minutes' => ['sometimes', 'integer', 'min:15', 'max:720'],
            'address' => ['sometimes', 'nullable', 'string', 'max:200'],
            'area' => ['sometimes', 'nullable', 'string', 'max:80'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[+0-9 ()-]{6,30}$/'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
