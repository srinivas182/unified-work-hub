<?php

declare(strict_types=1);

namespace App\Modules\Site\Http\Controllers;

use App\Modules\Site\Services\Inspections;
use App\Modules\Site\Services\SiteAccess;
use App\Modules\Site\Services\SiteLogs;
use App\Modules\Site\Services\Snags;
use App\Modules\Site\Services\Variations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The construction site on a job: variations, site logs, snags and inspections (Sprint 27B). */
final readonly class SiteController
{
    public function __construct(private Variations $variations, private SiteLogs $logs, private Snags $snags, private Inspections $inspections, private SiteAccess $site) {}

    public function variations(string $job): JsonResponse
    {
        return response()->json(['data' => $this->variations->list($job)]);
    }

    public function addVariation(Request $request, string $job): JsonResponse
    {
        $d = $request->validate(['title' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:4000'], 'amount_minor' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'extra_days' => ['nullable', 'integer', 'min:0', 'max:365'], 'photos' => ['nullable', 'array', 'max:6'], 'photos.*' => ['file', 'max:10240']]);

        return response()->json(['data' => $this->variations->create($job, (string) $d['title'], isset($d['description']) ? (string) $d['description'] : null,
            (int) $d['amount_minor'], (int) ($d['extra_days'] ?? 0), self::files($request, 'photos'))], 201);
    }

    public function sendVariation(string $variation): JsonResponse
    {
        return response()->json(['data' => $this->variations->send($variation)]);
    }

    public function invoiceVariations(string $job): JsonResponse
    {
        return response()->json(['data' => $this->variations->invoice($job)], 201);
    }

    public function logs(string $job): JsonResponse
    {
        return response()->json(['data' => $this->logs->list($job)]);
    }

    public function addLog(Request $request, string $job): JsonResponse
    {
        $d = $request->validate(['log_date' => ['nullable', 'string', 'max:10'], 'weather' => ['nullable', 'string', 'max:16'], 'temp_c' => ['nullable', 'integer'],
            'deliveries' => ['nullable', 'string', 'max:4000'], 'work_done' => ['nullable', 'string', 'max:4000'], 'issues' => ['nullable', 'string', 'max:4000'],
            'client_ref' => ['nullable', 'uuid'], 'photos' => ['nullable', 'array', 'max:10'], 'photos.*' => ['file', 'max:10240']]);
        /** @var array{log_date?: string|null, weather?: string|null, temp_c?: int|null, deliveries?: string|null, work_done?: string|null, issues?: string|null, client_ref?: string|null} $d */
        $d = array_intersect_key($d, array_flip(['log_date', 'weather', 'temp_c', 'deliveries', 'work_done', 'issues', 'client_ref']));

        return response()->json(['data' => $this->logs->add($job, $d, self::files($request, 'photos'))], 201);
    }

    public function snags(string $job): JsonResponse
    {
        return response()->json(['data' => $this->snags->list($job)]);
    }

    public function addSnag(Request $request, string $job): JsonResponse
    {
        $d = $request->validate(['title' => ['required', 'string', 'max:160'], 'location' => ['nullable', 'string', 'max:120'], 'assignee_id' => ['nullable', 'uuid'], 'photo' => ['nullable', 'file', 'max:10240']]);
        $photo = $request->file('photo');

        return response()->json(['data' => $this->snags->add($job, (string) $d['title'], isset($d['location']) ? (string) $d['location'] : null,
            isset($d['assignee_id']) ? (string) $d['assignee_id'] : null, $photo instanceof UploadedFile ? $photo : null)], 201);
    }

    public function fixSnag(Request $request, string $snag): JsonResponse
    {
        $request->validate(['photo' => ['nullable', 'file', 'max:10240'], 'reopen' => ['nullable', 'boolean']]);
        $photo = $request->file('photo');

        return response()->json(['data' => $this->snags->fix($snag, $photo instanceof UploadedFile ? $photo : null, $request->boolean('reopen'))]);
    }

    public function signoffLink(string $job): JsonResponse
    {
        return response()->json(['data' => $this->snags->signoffLink($job)], 201);
    }

    public function inspections(string $job): JsonResponse
    {
        return response()->json(['data' => $this->inspections->list($job)]);
    }

    public function recordInspection(Request $request, string $job): JsonResponse
    {
        $d = $request->validate(['checklist_id' => ['required', 'uuid'], 'results' => ['required', 'array', 'max:60'], 'results.*.item' => ['required', 'string', 'max:200'],
            'results.*.result' => ['required', 'string', 'in:pass,fail,na'], 'results.*.note' => ['nullable', 'string', 'max:300']]);
        /** @var list<array{item: string, result: string, note?: string|null}> $results */
        $results = array_values((array) $d['results']);

        return response()->json(['data' => $this->inspections->record($job, (string) $d['checklist_id'], $results)], 201);
    }

    public function checklists(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->inspections->checklists((string) $d['company_id'])]);
    }

    public function saveChecklist(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'max:120'], 'items' => ['required', 'array', 'max:60'], 'items.*' => ['string', 'max:200']]);

        return response()->json(['data' => $this->inspections->saveChecklist((string) $d['company_id'], isset($d['id']) ? (string) $d['id'] : null, (string) $d['name'],
            array_values(array_map('strval', (array) $d['items'])))]);
    }

    /** A site photo through its signed link (the signature is the permission). */
    public function photo(Request $request): StreamedResponse
    {
        $path = (string) $request->query('p', '');
        $group = (string) $request->attributes->get('uwh.group_id');
        abort_unless($group !== '' && str_starts_with($path, $group.'/') && ! str_contains($path, '..') && $this->site->disk()->exists($path), 404);

        return $this->site->disk()->download($path, basename($path), ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=1800']);
    }

    /** @return list<UploadedFile> */
    private static function files(Request $request, string $key): array
    {
        $files = $request->file($key);

        return array_values(array_filter(is_array($files) ? $files : [], fn ($f): bool => $f instanceof UploadedFile));
    }
}
