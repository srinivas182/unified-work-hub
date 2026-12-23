<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Http\Controllers;

use App\Modules\Delivery\Http\Requests\StopRequest;
use App\Modules\Delivery\Services\DeliveryAccess;
use App\Modules\Delivery\Services\Runs;
use App\Modules\Delivery\Services\Stops;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stops on jobs, the dispatch board and the driver's run (Sprint 28B). */
final readonly class DeliveryController
{
    public function __construct(private Stops $stops, private Runs $runs, private DeliveryAccess $delivery) {}

    public function forJob(string $job): JsonResponse
    {
        return response()->json(['data' => $this->stops->forJob($job)]);
    }

    public function add(StopRequest $request, string $job): JsonResponse
    {
        return response()->json(['data' => $this->stops->add($job, $request->validated())], 201);
    }

    public function update(StopRequest $request, string $stop): JsonResponse
    {
        return response()->json(['data' => $this->stops->update($stop, $request->validated())]);
    }

    public function remove(string $stop): Response
    {
        $this->stops->remove($stop);

        return response()->noContent();
    }

    public function board(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'date' => ['nullable', 'date']]);

        return response()->json(['data' => $this->stops->board((string) $d['company_id'], (string) ($d['date'] ?? ''))]);
    }

    public function move(Request $request, string $stop): JsonResponse
    {
        $d = $request->validate(['driver_id' => ['present', 'nullable', 'uuid'], 'index' => ['required', 'integer', 'min:0', 'max:500']]);

        return response()->json(['data' => $this->stops->move($stop, isset($d['driver_id']) ? (string) $d['driver_id'] : null, (int) $d['index'])]);
    }

    public function order(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'driver_id' => ['required', 'uuid'], 'date' => ['required', 'date']]);

        return response()->json(['data' => $this->stops->orderRun((string) $d['company_id'], (string) $d['driver_id'], (string) $d['date'])]);
    }

    public function myRun(Request $request): JsonResponse
    {
        $d = $request->validate(['date' => ['nullable', 'date']]);

        return response()->json(['data' => $this->runs->mine(isset($d['date']) ? (string) $d['date'] : null)]);
    }

    public function arrive(string $stop): JsonResponse
    {
        return response()->json(['data' => $this->runs->arrive($stop)]);
    }

    public function complete(Request $request, string $stop): JsonResponse
    {
        $d = $request->validate(['client_ref' => ['nullable', 'uuid'], 'photos' => ['nullable', 'array', 'max:6'], 'photos.*' => ['file', 'max:10240'],
            'signature' => ['nullable', 'string', 'max:20000'], 'signed_by' => ['nullable', 'string', 'max:120'], 'code' => ['nullable', 'string', 'max:8'],
            'note' => ['nullable', 'string', 'max:500'], 'lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180']]);

        return response()->json(['data' => $this->runs->complete($stop, isset($d['client_ref']) ? (string) $d['client_ref'] : null, self::files($request, 'photos'),
            isset($d['signature']) ? (string) $d['signature'] : null, isset($d['signed_by']) ? (string) $d['signed_by'] : null, isset($d['code']) ? (string) $d['code'] : null,
            isset($d['note']) ? (string) $d['note'] : null, isset($d['lat']) ? (float) $d['lat'] : null, isset($d['lng']) ? (float) $d['lng'] : null)]);
    }

    public function fail(Request $request, string $stop): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:300'], 'photos' => ['nullable', 'array', 'max:3'], 'photos.*' => ['file', 'max:10240']]);

        return response()->json(['data' => $this->runs->fail($stop, (string) $d['reason'], self::files($request, 'photos'))]);
    }

    public function photo(Request $request): StreamedResponse
    {
        $path = (string) $request->query('p', '');
        $group = (string) $request->attributes->get('uwh.group_id');
        abort_unless($group !== '' && str_starts_with($path, $group.'/') && ! str_contains($path, '..') && $this->delivery->disk()->exists($path), 404);

        return $this->delivery->disk()->download($path, basename($path), ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=1800']);
    }

    /** @return list<UploadedFile> */
    private static function files(Request $request, string $key): array
    {
        $files = $request->file($key);

        return array_values(array_filter(is_array($files) ? $files : [], fn ($f): bool => $f instanceof UploadedFile));
    }
}
